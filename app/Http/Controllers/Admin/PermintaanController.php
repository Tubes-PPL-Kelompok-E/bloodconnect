<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermintaanRequest;
use App\Models\Instansi;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use App\Models\PermintaanDarah;
use App\Models\User;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PermintaanController extends Controller
{
    // Daftar permintaan: CITO selalu di atas, lalu yang terbaru
    public function index(Request $request)
    {
        $status = $request->query('status');

        $permintaan = PermintaanDarah::with(['instansi', 'kantong'])
            ->when(array_key_exists((string) $status, PermintaanDarah::STATUS), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN prioritas = 'cito' THEN 0 ELSE 1 END")
            ->orderByDesc('diajukan_pada')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $hitung = PermintaanDarah::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        // Stok siap (Ready, belum kedaluwarsa) per golongan, rhesus, dan komponen
        $stokSiap = KantongDarah::where('status', 'ready')
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->selectRaw('golongan, rhesus, komponen, count(*) as total')
            ->groupBy('golongan', 'rhesus', 'komponen')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->golongan}|{$r->rhesus}|{$r->komponen}" => (int) $r->total]);

        return view('admin.permintaan', [
            'title'      => 'Permintaan RS',
            'permintaan' => $permintaan,
            'hitung'     => $hitung,
            'stokSiap'   => $stokSiap,
            'status'     => $status,
        ]);
    }

    public function create()
    {
        return view('admin.permintaan.create', [
            'title'       => 'Catat Permintaan RS',
            'rumahSakit'  => Instansi::where('tipe', 'rumah_sakit')->orderBy('nama')->get(),
        ]);
    }

    public function store(StorePermintaanRequest $request)
    {
        $data = $request->validated();
        $data['status'] = 'menunggu';
        $data['diajukan_pada'] = now();
        $data['dibuat_oleh'] = $request->user()->id;
        $data['stok_kurang'] = PermintaanDarah::stokKurang($data['golongan'], $data['rhesus'], $data['komponen'], (int) $data['jumlah']);

        $permintaan = PermintaanDarah::buat($data);
        LogTransaksi::catat('permintaan_diajukan', 'permintaan', $permintaan->id,
            "Permintaan {$permintaan->kode} dicatat oleh petugas ({$permintaan->kebutuhanTeks()}).",
            ['baru' => ['kode' => $permintaan->kode, 'prioritas' => $permintaan->prioritas]]);

        return redirect()->route('admin.permintaan')
            ->with('success', "Permintaan {$permintaan->kode} berhasil dicatat dan menunggu persetujuan.");
    }

    /** Validasi: alokasikan kantong dengan kedaluwarsa terdekat (FEFO) dan tugaskan kurir. */
    public function validasi(Request $request, PermintaanDarah $permintaan)
    {
        $data = $request->validate([
            'kurir_nama'      => ['required', 'string', 'max:100'],
            'kurir_kendaraan' => ['required', 'string', 'max:30'],
            'sebagian'        => ['nullable', 'boolean'],
            'estimasi_menit'  => ['nullable', 'integer', 'between:5,2880'],
        ], [
            'kurir_nama.required'      => 'Nama kurir wajib diisi.',
            'kurir_kendaraan.required' => 'Nomor kendaraan kurir wajib diisi.',
        ]);

        $sebagian = (bool) ($data['sebagian'] ?? false);
        $dialokasi = 0;

        try {
            DB::transaction(function () use ($permintaan, $data, $request, $sebagian, &$dialokasi) {
                $p = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

                if ($p->status !== 'menunggu') {
                    throw new RuntimeException('Permintaan ini sudah diproses.');
                }

                $kandidat = KantongDarah::where('status', 'ready')
                    ->where('golongan', $p->golongan)
                    ->where('rhesus', $p->rhesus)
                    ->where('komponen', $p->komponen)
                    ->whereDate('tanggal_kedaluwarsa', '>=', today())
                    ->orderBy('tanggal_kedaluwarsa')   // FEFO: yang paling cepat kedaluwarsa dulu
                    ->orderBy('id')
                    ->limit($p->jumlah)
                    ->lockForUpdate()
                    ->get();

                if ($kandidat->count() < $p->jumlah && (! $sebagian || $kandidat->isEmpty())) {
                    throw new RuntimeException(
                        "Stok siap tidak mencukupi: tersedia {$kandidat->count()} dari {$p->jumlah} kantong {$p->golonganLengkap()} " . strtoupper($p->komponen) . '.'
                        . ($kandidat->isNotEmpty() ? ' Pilih "alokasi sebagian" untuk mengirim yang tersedia.' : '')
                    );
                }
                $dialokasi = $kandidat->count();

                foreach ($kandidat as $kantong) {
                    $kantong->update(['status' => 'reserved', 'lokasi_simpan' => "Dialokasikan {$p->kode}"]);
                    LogTransaksi::catat('kantong_keluar', 'kantong', $kantong->id,
                        "Kantong {$kantong->kode_batch} dialokasikan (FEFO) dan dikirim untuk {$p->kode}.",
                        ['lama' => ['status' => 'ready'], 'baru' => $kantong->untukLog() + ['status' => 'reserved', 'permintaan' => $p->kode]]);
                }
                $p->kantong()->attach($kandidat->pluck('id')->all());

                $p->update([
                    'status'             => 'dalam_perjalanan',
                    'kurir_nama'         => $data['kurir_nama'],
                    'kurir_kendaraan'    => $data['kurir_kendaraan'],
                    'jumlah_dialokasi'   => $dialokasi,
                    'berangkat_pada'     => now(),
                    'estimasi_tiba_pada' => now()->addMinutes((int) ($data['estimasi_menit'] ?? 60)),
                    'divalidasi_oleh'    => $request->user()->id,
                    'divalidasi_pada'    => now(),
                ]);

                if ($dialokasi < $p->jumlah) {
                    LogTransaksi::catat('permintaan_sebagian', 'permintaan', $p->id,
                        "Permintaan {$p->kode} dialokasikan sebagian: {$dialokasi} dari {$p->jumlah} kantong.",
                        ['baru' => ['diminta' => $p->jumlah, 'dialokasi' => $dialokasi]]);
                }
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['permintaan' => $e->getMessage()]);
        }

        if ($dialokasi < $permintaan->jumlah) {
            $sisa = $permintaan->jumlah - $dialokasi;
            $this->beritahuRs($permintaan->fresh(), 'Permintaan disetujui sebagian',
                "Permintaan {$permintaan->kode} disetujui sebagian: {$dialokasi} dari {$permintaan->jumlah} kantong dikirim; kekurangan {$sisa} kantong. Kurir {$data['kurir_nama']} ditugaskan.");

            return back()->with('success', "Permintaan {$permintaan->kode} dialokasikan sebagian ({$dialokasi} dari {$permintaan->jumlah}). "
                . "Kekurangan {$sisa} kantong: pertimbangkan memanggil pendonor golongan {$permintaan->golonganLengkap()} di menu Pendonor > Panggil Pendonor.")
                ->with('saran_panggilan', ['golongan' => $permintaan->golongan, 'rhesus' => $permintaan->rhesus]);
        }

        $this->beritahuRs($permintaan->fresh(), 'Permintaan disetujui', "Permintaan {$permintaan->kode} disetujui. Kantong dialokasikan (FEFO) dan kurir {$data['kurir_nama']} ditugaskan.");

        return back()->with('success', "Permintaan {$permintaan->kode} divalidasi. Kantong dialokasikan (FEFO) dan kurir ditugaskan.");
    }

    public function tolak(Request $request, PermintaanDarah $permintaan)
    {
        $data = $request->validate(
            ['alasan_penolakan' => ['required', 'string', 'max:255']],
            ['alasan_penolakan.required' => 'Alasan penolakan wajib diisi.']
        );

        $berhasil = $permintaan->ubahJikaStatus('menunggu', [
            'status'           => 'ditolak',
            'alasan_penolakan' => $data['alasan_penolakan'],
            'divalidasi_oleh'  => $request->user()->id,
            'divalidasi_pada'  => now(),
        ], fn (PermintaanDarah $p) => LogTransaksi::catat('permintaan_ditolak', 'permintaan', $p->id,
            "Permintaan {$p->kode} ditolak: {$data['alasan_penolakan']}",
            ['lama' => ['status' => 'menunggu'], 'baru' => ['status' => 'ditolak', 'alasan' => $data['alasan_penolakan']]]));

        if (! $berhasil) {
            return back()->withErrors(['permintaan' => 'Hanya permintaan yang menunggu persetujuan yang dapat ditolak.']);
        }

        $this->beritahuRs($permintaan, 'Permintaan ditolak', "Permintaan {$permintaan->kode} ditolak: {$data['alasan_penolakan']}");

        return back()->with('success', "Permintaan {$permintaan->kode} ditolak.");
    }

    /** Perbarui suhu cold box dan posisi kurir selama pengiriman. */
    public function lacak(Request $request, PermintaanDarah $permintaan)
    {
        $data = $request->validate([
            'suhu_cold_box'   => ['nullable', 'numeric', 'between:-10,30'],
            'posisi_terakhir' => ['nullable', 'string', 'max:150'],
        ], [
            'suhu_cold_box.numeric' => 'Suhu cold box harus berupa angka.',
            'suhu_cold_box.between' => 'Suhu cold box harus antara -10 dan 30 derajat Celsius.',
        ]);

        $berhasil = $permintaan->ubahJikaStatus('dalam_perjalanan', array_filter($data, fn ($v) => $v !== null && $v !== ''));
        if (! $berhasil) {
            return back()->withErrors(['permintaan' => 'Pelacakan hanya untuk permintaan yang sedang dalam perjalanan.']);
        }

        // Suhu di luar rentang aman memberi peringatan dan notifikasi ke Petugas.
        if ($permintaan->fresh()->suhuDiLuarRentang() === true && isset($data['suhu_cold_box'])) {
            $min = config('bloodconnect.suhu_aman.min');
            $maks = config('bloodconnect.suhu_aman.maks');
            LogTransaksi::catat('suhu_di_luar_rentang', 'permintaan', $permintaan->id,
                "Suhu cold box {$data['suhu_cold_box']} °C pada {$permintaan->kode} di luar rentang aman ({$min}-{$maks} °C).",
                ['baru' => ['suhu' => (float) $data['suhu_cold_box']]]);
            $notif = app(NotifikasiService::class);
            $notif->kirim($notif->petugasBankDarah(), 'peringatan', "Suhu cold box di luar rentang: {$permintaan->kode}",
                "Suhu {$data['suhu_cold_box']} °C di luar rentang aman {$min}-{$maks} °C. Segera periksa pengiriman.", route('admin.permintaan'));

            return back()->with('success', "Data perjalanan {$permintaan->kode} diperbarui.")
                ->with('warning', "PERINGATAN: suhu {$data['suhu_cold_box']} °C di luar rentang aman {$min}-{$maks} °C.");
        }

        return back()->with('success', "Data perjalanan {$permintaan->kode} diperbarui.");
    }

    public function selesai(Request $request, PermintaanDarah $permintaan)
    {
        try {
            $permintaan->tandaiDiterima();
        } catch (\DomainException) {
            return back()->withErrors(['permintaan' => 'Hanya permintaan yang sedang dalam perjalanan yang dapat ditandai diterima.']);
        }

        return back()->with('success', "Permintaan {$permintaan->kode} selesai diterima RS.");
    }

    /** Beri tahu semua Admin RS pada rumah sakit peminta. */
    private function beritahuRs(PermintaanDarah $p, string $judul, string $pesan): void
    {
        $nama = $p->instansi?->nama;
        $penerima = $nama ? User::role('petugas_rs')->where('instansi', $nama)->get() : collect();

        app(NotifikasiService::class)->kirim($penerima, 'permintaan', $judul, $pesan, route('rs.permintaan.show', $p));
    }
}
