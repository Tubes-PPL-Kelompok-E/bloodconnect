<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogTransaksi;
use App\Services\LaporanPasokanService;
use App\Services\XlsxWriter;
use Illuminate\Http\Request;

/** Laporan bulanan pasokan + ekspor Excel/CSV. */
class LaporanController extends Controller
{
    public function __construct(private LaporanPasokanService $laporan)
    {
    }

    public function index(Request $request)
    {
        [$tahun, $bulan] = $this->periode($request);

        if (! $this->laporan->periodeValid($tahun, $bulan)) {
            return redirect()->route('admin.laporan')->withErrors(['periode' => 'Periode tidak valid atau berada di masa depan. Pilih bulan yang sudah berjalan.']);
        }

        return view('admin.laporan', [
            'title' => 'Laporan',
            'rekap' => $this->laporan->rekap($tahun, $bulan),
            'tahun' => $tahun,
            'bulan' => $bulan,
            'audit' => LogTransaksi::orderByDesc('id')->limit(25)->get(),
        ]);
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);
        [$tahun, $bulan] = $this->periode($request);

        if (! $this->laporan->periodeValid($tahun, $bulan)) {
            return redirect()->route('admin.laporan')->withErrors(['periode' => 'Periode tidak valid atau berada di masa depan. Pilih bulan yang sudah berjalan.']);
        }

        $rekap = $this->laporan->rekap($tahun, $bulan);
        $baris = [['Golongan Darah', 'Kantong Masuk', 'Keluar (Terkirim RS)', 'Kedaluwarsa', 'Dimusnahkan', 'Stok Siap (Ready)']];
        foreach (array_merge($rekap['baris'], [$rekap['total']]) as $b) {
            $baris[] = [$b['golongan'], $b['masuk'], $b['keluar'], $b['kedaluwarsa'], $b['dimusnahkan'], $b['stok_siap']];
        }
        $nama = sprintf('laporan-pasokan-%04d-%02d.%s', $tahun, $bulan, $format);

        LogTransaksi::catat('laporan_diekspor', 'laporan', null,
            sprintf('Laporan pasokan %02d/%04d diekspor (%s).', $bulan, $tahun, strtoupper($format)),
            ['baru' => ['tahun' => $tahun, 'bulan' => $bulan, 'format' => $format]]);

        if ($format === 'xlsx') {
            $isi = XlsxWriter::buat($baris, 'Pasokan ' . $rekap['periode']->translatedFormat('F Y'), [0, count($baris) - 1]);

            return response($isi, 200, [
                'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"$nama\"",
            ]);
        }

        return response()->streamDownload(function () use ($baris) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            foreach ($baris as $b) {
                fputcsv($out, $b);
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0:int,1:int} [tahun, bulan]; default bulan berjalan */
    private function periode(Request $request): array
    {
        return [(int) $request->query('tahun', now()->year), (int) $request->query('bulan', now()->month)];
    }
}
