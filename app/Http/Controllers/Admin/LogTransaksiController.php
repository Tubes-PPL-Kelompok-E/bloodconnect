<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CatatanTinjauan;
use App\Models\LogTransaksi;
use App\Services\XlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Telusur log transaksi, lihat detail, ekspor, dan beri catatan tinjauan.
 * Log bersifat tambah-saja: tidak ada rute untuk mengubah atau menghapusnya (alur alternatif 3a).
 */
class LogTransaksiController extends Controller
{
    public function index(Request $request)
    {
        $f = $this->filter($request);

        return view('admin.log.index', [
            'title'  => 'Log Audit',
            'logs'   => $this->query($f)->orderByDesc('id')->paginate(20)->withQueryString(),
            'f'      => $f,
            'batas'  => config('bloodconnect.batas_ekspor_log'),
        ]);
    }

    public function show(LogTransaksi $log)
    {
        return view('admin.log.show', [
            'title'   => 'Detail Log #' . $log->id,
            'log'     => $log->load('catatanTinjauan'),
        ]);
    }

    public function catatan(Request $request, LogTransaksi $log)
    {
        $data = $request->validate(
            ['catatan' => ['required', 'string', 'max:1000']],
            ['catatan.required' => 'Catatan tinjauan wajib diisi.']
        );

        $c = CatatanTinjauan::create([
            'log_id' => $log->id, 'user_id' => $request->user()->id,
            'nama_pengguna' => $request->user()->name, 'catatan' => $data['catatan'], 'created_at' => now(),
        ]);

        LogTransaksi::catat('catatan_tinjauan', 'log', $log->id,
            "Catatan tinjauan #{$c->id} ditambahkan pada log #{$log->id}.", ['baru' => ['catatan_id' => $c->id]]);

        return back()->with('success', 'Catatan tinjauan disimpan. Catatan tidak dapat diubah atau dihapus.');
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);
        $f = $this->filter($request);
        $query = $this->query($f);

        $jumlah = (clone $query)->count();
        if ($jumlah === 0) {
            return back()->withErrors(['ekspor' => 'Tidak ada log yang sesuai filter, tidak ada yang dapat diekspor.']);
        }
        $batas = config('bloodconnect.batas_ekspor_log');
        if ($jumlah > $batas) {
            return back()->withErrors(['ekspor' => "Jumlah baris ($jumlah) melebihi batas ekspor $batas. Persempit rentang tanggal atau filter."]);
        }

        $baris = [['ID', 'Waktu', 'Pengguna', 'Aksi', 'Entitas', 'ID Entitas', 'Ringkasan', 'IP']];
        $query->orderBy('id')->each(function (LogTransaksi $l) use (&$baris) {
            $baris[] = [$l->id, $l->created_at->format('Y-m-d H:i:s'), $l->nama_pengguna ?? '-', $l->labelAksi(),
                LogTransaksi::ENTITAS[$l->entitas_tipe] ?? $l->entitas_tipe, $l->entitas_id ?? '', $l->ringkasan, $l->ip_address ?? ''];
        });

        // Catat setelah data diambil, agar baris ekspor itu sendiri tidak ikut terekspor.
        LogTransaksi::catat('log_diekspor', 'log', null,
            "Log audit diekspor ($jumlah baris, " . strtoupper($format) . ').',
            ['baru' => ['jumlah' => $jumlah, 'format' => $format, 'filter' => array_filter($f)]]);

        $nama = 'log-audit-' . now()->format('Ymd-His') . ".$format";
        if ($format === 'xlsx') {
            return response(XlsxWriter::buat($baris, 'Log Audit', [0]), 200, [
                'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"$nama\"",
            ]);
        }

        return response()->streamDownload(function () use ($baris) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($baris as $b) {
                fputcsv($out, $b);
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{dari:?string,sampai:?string,pengguna:?string,entitas:?string,aksi:?string} */
    private function filter(Request $r): array
    {
        $v = $r->validate([
            'dari' => ['nullable', 'date'], 'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'pengguna' => ['nullable', 'string', 'max:100'], 'entitas' => ['nullable', 'string', 'max:40'], 'aksi' => ['nullable', 'string', 'max:40'],
        ], ['sampai.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);

        return [
            'dari' => $v['dari'] ?? null, 'sampai' => $v['sampai'] ?? null, 'pengguna' => $v['pengguna'] ?? null,
            'entitas' => $v['entitas'] ?? null, 'aksi' => $v['aksi'] ?? null,
        ];
    }

    private function query(array $f): Builder
    {
        return LogTransaksi::query()
            ->when($f['dari'], fn ($q, $d) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($d)->startOfDay()))
            ->when($f['sampai'], fn ($q, $d) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($d)->endOfDay()))
            ->when($f['pengguna'], fn ($q, $n) => $q->whereLike('nama_pengguna', "%{$n}%"))
            ->when($f['entitas'], fn ($q, $e) => $q->where('entitas_tipe', $e))
            ->when($f['aksi'], fn ($q, $a) => $q->where('aksi', $a));
    }
}
