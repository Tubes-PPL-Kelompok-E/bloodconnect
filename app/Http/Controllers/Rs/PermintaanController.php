<?php

namespace App\Http\Controllers\Rs;

use App\Http\Controllers\Controller;
use App\Models\LogTransaksi;
use App\Models\PermintaanDarah;
use App\Services\NotifikasiService;
use App\Services\StokService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Portal Admin RS: ajukan permintaan, pantau pengiriman, konfirmasi penerimaan.
 * Admin RS hanya dapat melihat dan mengubah permintaan milik rumah sakitnya sendiri.
 */
class PermintaanController extends Controller
{
    public function index(Request $request)
    {
        $rs = $request->user()->instansiRs();
        $status = $request->query('status');
        $milik = fn () => PermintaanDarah::where('instansi_id', $rs?->id ?? 0);

        return view('rs.permintaan.index', [
            'title'      => 'Permintaan Saya',
            'rs'         => $rs,
            'status'     => $status,
            'permintaan' => $milik()->with('instansi')
                ->when(array_key_exists((string) $status, PermintaanDarah::STATUS), fn ($q) => $q->where('status', $status))
                ->orderByRaw("CASE WHEN prioritas = 'cito' THEN 0 ELSE 1 END")
                ->orderByDesc('diajukan_pada')->orderByDesc('id')
                ->paginate(10)->withQueryString(),
            'hitung'     => $milik()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function create(Request $request, StokService $stok)
    {
        return view('rs.permintaan.create', [
            'title' => 'Ajukan Permintaan Darah',
            'rs'    => $request->user()->instansiRs(),
            'stok'  => $stok->stokSiapPerKombinasi(),
        ]);
    }

    public function store(Request $request, NotifikasiService $notifikasi)
    {
        $rs = $request->user()->instansiRs();
        if (! $rs) {
            return back()->withInput()->withErrors(['instansi' => 'Akun Anda belum terhubung dengan data rumah sakit. Hubungi Admin PMI.']);
        }

        $data = $request->validate($this->aturan(), $this->pesan());

        $permintaan = PermintaanDarah::buat($data + [
            'instansi_id'   => $rs->id,
            'status'        => 'menunggu',
            'diajukan_pada' => now(),
            'dibuat_oleh'   => $request->user()->id,
            'stok_kurang'   => PermintaanDarah::stokKurang($data['golongan'], $data['rhesus'], $data['komponen'], (int) $data['jumlah']),
        ]);

        LogTransaksi::catat('permintaan_diajukan', 'permintaan', $permintaan->id,
            "Permintaan {$permintaan->kode} diajukan oleh {$rs->nama} ({$permintaan->kebutuhanTeks()}, " . strtoupper($permintaan->prioritas) . ').',
            ['baru' => ['kode' => $permintaan->kode, 'prioritas' => $permintaan->prioritas, 'stok_kurang' => $permintaan->stok_kurang]]);

        $notifikasi->kirim(
            $notifikasi->petugasBankDarah(), 'permintaan',
            ($permintaan->prioritas === 'cito' ? '[CITO] ' : '') . "Permintaan darah baru {$permintaan->kode}",
            "{$rs->nama} meminta {$permintaan->kebutuhanTeks()} {$permintaan->golonganLengkap()} untuk pasien {$permintaan->nama_pasien}." . ($permintaan->stok_kurang ? ' Stok PMI kurang.' : ''),
            route('admin.permintaan')
        );

        return redirect()->route('rs.permintaan.show', $permintaan)->with('success',
            "Permintaan {$permintaan->kode} terkirim dan menunggu persetujuan Petugas Bank Darah."
            . ($permintaan->stok_kurang ? ' Catatan: stok PMI saat ini kurang dari jumlah yang diminta.' : ''));
    }

    public function show(Request $request, PermintaanDarah $permintaan)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        return view('rs.permintaan.show', [
            'title'      => $permintaan->kode,
            'permintaan' => $permintaan->load(['instansi', 'kantong']),
            'audit'      => LogTransaksi::where('entitas_tipe', 'permintaan')->where('entitas_id', $permintaan->id)->orderBy('id')->get(),
        ]);
    }

    /** Konfirmasi penerimaan; hanya saat status Dalam Perjalanan. */
    public function konfirmasi(Request $request, PermintaanDarah $permintaan, NotifikasiService $notifikasi)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        $data = $request->validate([
            'kondisi' => ['nullable', 'in:baik,bermasalah'],
            'catatan' => ['nullable', 'string', 'max:500', 'required_if:kondisi,bermasalah'],
        ], ['catatan.required_if' => 'Catatan wajib diisi bila kantong tidak sesuai atau bermasalah.']);

        // Kantong tidak sesuai / bermasalah. Pengiriman TIDAK diselesaikan sampai Petugas menanggapi.
        if (($data['kondisi'] ?? 'baik') === 'bermasalah') {
            $berhasil = $permintaan->ubahJikaStatus('dalam_perjalanan',
                ['kondisi_bermasalah' => true, 'catatan_penerimaan' => $data['catatan']],
                fn (PermintaanDarah $p) => LogTransaksi::catat('penerimaan_bermasalah', 'permintaan', $p->id,
                    "RS melaporkan kantong {$p->kode} bermasalah: {$data['catatan']}", ['baru' => ['catatan' => $data['catatan']]]));
            if (! $berhasil) {
                return back()->withErrors(['permintaan' => 'Konfirmasi hanya tersedia saat pengiriman berstatus Dalam Perjalanan.']);
            }
            $notifikasi->kirim($notifikasi->petugasBankDarah(), 'peringatan', "Penerimaan bermasalah: {$permintaan->kode}",
                "{$request->user()->name} melaporkan: {$data['catatan']}", route('admin.permintaan'));

            return back()->with('warning', 'Laporan dikirim ke Petugas Bank Darah. Status pengiriman tetap Dalam Perjalanan sampai ditanggapi.');
        }

        try {
            $permintaan->tandaiDiterima();
        } catch (\DomainException) {
            return back()->withErrors(['permintaan' => 'Konfirmasi hanya tersedia saat pengiriman berstatus Dalam Perjalanan.']);
        }

        $notifikasi->kirim($notifikasi->petugasBankDarah(), 'permintaan', "Penerimaan {$permintaan->kode} dikonfirmasi",
            "{$request->user()->name} mengonfirmasi darah untuk {$permintaan->kode} sudah diterima.", route('admin.permintaan'));

        return back()->with('success', "Penerimaan {$permintaan->kode} dikonfirmasi. Permintaan selesai.");
    }

        /** Riwayat penerimaan: permintaan milik rumah sakit ini yang sudah dikonfirmasi diterima. */
    public function riwayatPenerimaan(Request $request)
    {
        $rs = $request->user()->instansiRs();

        return view('rs.penerimaan.index', [
            'title'      => 'Riwayat Penerimaan Darah',
            'rs'         => $rs,
            'permintaan' => PermintaanDarah::where('instansi_id', $rs?->id ?? 0)
                ->where('status', 'diterima')
                ->with('kantong')
                ->orderByDesc('selesai_pada')->orderByDesc('id')
                ->paginate(10),
        ]);
    }

        /** Ubah catatan kondisi kantong pada permintaan yang sudah diterima. */
    public function ubahCatatan(Request $request, PermintaanDarah $permintaan)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:500']]);
        $lama = $permintaan->catatan_penerimaan;
        $baru = $data['catatan'] ?? null;

        $berhasil = $permintaan->ubahJikaStatus('diterima', ['catatan_penerimaan' => $baru],
            fn (PermintaanDarah $p) => LogTransaksi::catat('catatan_penerimaan_diubah', 'permintaan', $p->id,
                "Catatan kondisi penerimaan {$p->kode} diubah.", ['lama' => ['catatan' => $lama], 'baru' => ['catatan' => $baru]]));

        if (! $berhasil) {
            return back()->withErrors(['permintaan' => 'Catatan hanya dapat diubah pada permintaan yang sudah diterima.']);
        }

        return back()->with('success', "Catatan penerimaan {$permintaan->kode} diperbarui.");
    }

        /** Batalkan konfirmasi penerimaan yang salah. */
    public function batalkanKonfirmasi(Request $request, PermintaanDarah $permintaan, NotifikasiService $notifikasi)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        try {
            $permintaan->batalkanPenerimaan();
        } catch (\DomainException $e) {
            return back()->withErrors(['permintaan' => $e->getMessage()]);
        }

        $notifikasi->kirim($notifikasi->petugasBankDarah(), 'peringatan', "Konfirmasi penerimaan {$permintaan->kode} dibatalkan",
            "{$request->user()->name} membatalkan konfirmasi penerimaan {$permintaan->kode}; status kembali Dalam Perjalanan.", route('admin.permintaan'));

        return back()->with('success', "Konfirmasi penerimaan {$permintaan->kode} dibatalkan. Status kembali Dalam Perjalanan.");
    }

    /** Admin RS dapat mengubah permintaan selama masih menunggu persetujuan. */
    public function edit(Request $request, PermintaanDarah $permintaan, StokService $stok)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        if ($permintaan->status !== 'menunggu') {
            return redirect()->route('rs.permintaan.show', $permintaan)
                ->withErrors(['permintaan' => 'Hanya permintaan yang masih menunggu persetujuan yang dapat diubah.']);
        }

        return view('rs.permintaan.create', [
            'title'      => 'Ubah Permintaan Darah',
            'rs'         => $request->user()->instansiRs(),
            'stok'       => $stok->stokSiapPerKombinasi(),
            'permintaan' => $permintaan,
        ]);
    }

    public function update(Request $request, PermintaanDarah $permintaan, NotifikasiService $notifikasi)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        $data = $request->validate($this->aturan(), $this->pesan());
        $lama = $permintaan->only(array_keys($data));

        $berhasil = $permintaan->ubahJikaStatus('menunggu', $data + [
            'stok_kurang' => PermintaanDarah::stokKurang($data['golongan'], $data['rhesus'], $data['komponen'], (int) $data['jumlah']),
        ], fn (PermintaanDarah $p) => LogTransaksi::catat('permintaan_diubah', 'permintaan', $p->id,
            "Permintaan {$p->kode} diubah oleh rumah sakit ({$p->kebutuhanTeks()}).", ['lama' => $lama, 'baru' => $data]));

        if (! $berhasil) {
            return redirect()->route('rs.permintaan.show', $permintaan)
                ->withErrors(['permintaan' => 'Permintaan sudah diproses, jadi tidak dapat diubah lagi.']);
        }

        $notifikasi->kirim($notifikasi->petugasBankDarah(), 'permintaan', "Permintaan {$permintaan->kode} diubah",
            "{$request->user()->name} mengubah permintaan {$permintaan->kode}: {$permintaan->kebutuhanTeks()} {$permintaan->golonganLengkap()}.",
            route('admin.permintaan'));

        return redirect()->route('rs.permintaan.show', $permintaan)->with('success', "Permintaan {$permintaan->kode} diperbarui.");
    }

    /** Admin RS dapat membatalkan permintaan selama masih menunggu persetujuan. */
    public function batalkan(Request $request, PermintaanDarah $permintaan)
    {
        $this->pastikanMilikSaya($request, $permintaan);

        $berhasil = $permintaan->ubahJikaStatus('menunggu', ['status' => 'dibatalkan'],
            fn (PermintaanDarah $p) => LogTransaksi::catat('permintaan_dibatalkan', 'permintaan', $p->id,
                "Permintaan {$p->kode} dibatalkan oleh rumah sakit.",
                ['lama' => ['status' => 'menunggu'], 'baru' => ['status' => 'dibatalkan']]));

        if (! $berhasil) {
            return back()->withErrors(['permintaan' => 'Hanya permintaan yang masih menunggu persetujuan yang dapat dibatalkan.']);
        }

        return redirect()->route('rs.permintaan')->with('success', "Permintaan {$permintaan->kode} dibatalkan.");
    }

    private function aturan(): array
    {
        return [
            'prioritas'   => ['required', Rule::in(['cito', 'rutin'])],
            'nama_pasien' => ['required', 'string', 'max:100'],
            'no_rm'       => ['required', 'string', 'max:30'],
            'ruang'       => ['nullable', 'string', 'max:100'],
            'komponen'    => ['required', Rule::in(['prc', 'wb', 'tc', 'ffp'])],
            'golongan'    => ['required', Rule::in(['A', 'B', 'AB', 'O'])],
            'rhesus'      => ['required', Rule::in(['pos', 'neg'])],
            'jumlah'      => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }

    private function pesan(): array
    {
        return [
            'nama_pasien.required' => 'Nama pasien wajib diisi.',
            'no_rm.required'       => 'Nomor rekam medis wajib diisi.',
            'jumlah.min'           => 'Jumlah kantong minimal 1.',
            'jumlah.max'           => 'Jumlah kantong maksimal 50 per permintaan.',
        ];
    }

    private function pastikanMilikSaya(Request $request, PermintaanDarah $permintaan): void
    {
        $rs = $request->user()->instansiRs();
        abort_unless($rs && $permintaan->instansi_id === $rs->id, 403, 'Permintaan ini milik rumah sakit lain.');
    }
}
