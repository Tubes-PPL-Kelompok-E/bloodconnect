<?php

namespace App\Services;

use App\Models\BatasMinimumStok;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use Carbon\Carbon;

/**
 * Rekap pasokan bulanan.
 *
 * Masuk, Keluar, Kedaluwarsa, dan Dimusnahkan dihitung dari log_transaksi pada periode itu,
 * sehingga laporan selalu cocok dengan jejak audit. Stok siap adalah kondisi saat ini.
 */
class LaporanPasokanService
{
    /** Aksi log yang dihitung, dipetakan ke kolom laporan. */
    public const KOLOM = [
        'kantong_masuk'       => 'masuk',
        'kantong_keluar'      => 'keluar',
        'kantong_kedaluwarsa' => 'kedaluwarsa',
        'kantong_dimusnahkan' => 'dimusnahkan',
    ];

    /** @return array{periode:Carbon,baris:array<int,array>,total:array,ada_transaksi:bool} */
    public function rekap(int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $akhir = $awal->copy()->endOfMonth();

        $baris = [];
        foreach (BatasMinimumStok::GOLONGAN as $g) {
            foreach (BatasMinimumStok::RHESUS as $r => $simbol) {
                $baris["$g|$r"] = [
                    'golongan' => "Gol. $g ($simbol)",
                    'masuk' => 0, 'keluar' => 0, 'kedaluwarsa' => 0, 'dimusnahkan' => 0, 'stok_siap' => 0,
                ];
            }
        }

        $adaTransaksi = false;
        LogTransaksi::whereIn('aksi', array_keys(self::KOLOM))
            ->whereBetween('created_at', [$awal, $akhir])
            ->orderBy('id')
            ->each(function (LogTransaksi $log) use (&$baris, &$adaTransaksi) {
                $kunci = ($log->nilai_baru['golongan'] ?? '') . '|' . ($log->nilai_baru['rhesus'] ?? '');
                if (isset($baris[$kunci])) {
                    $baris[$kunci][self::KOLOM[$log->aksi]]++;
                    $adaTransaksi = true;
                }
            });

        KantongDarah::siapPakai()
            ->selectRaw('golongan, rhesus, count(*) as total')
            ->groupBy('golongan', 'rhesus')
            ->get()
            ->each(function ($r) use (&$baris) {
                $baris["{$r->golongan}|{$r->rhesus}"]['stok_siap'] = (int) $r->total;
            });

        $total = ['golongan' => 'Total Keseluruhan'];
        foreach (['masuk', 'keluar', 'kedaluwarsa', 'dimusnahkan', 'stok_siap'] as $k) {
            $total[$k] = array_sum(array_column($baris, $k));
        }

        return ['periode' => $awal, 'baris' => array_values($baris), 'total' => $total, 'ada_transaksi' => $adaTransaksi];
    }

    /** Periode valid: bulan 1-12, tahun wajar, dan tidak di masa depan (alur alternatif 2a). */
    public function periodeValid(int $tahun, int $bulan): bool
    {
        if ($bulan < 1 || $bulan > 12 || $tahun < 2020) {
            return false;
        }

        return Carbon::create($tahun, $bulan, 1)->startOfMonth()->lessThanOrEqualTo(today()->startOfMonth());
    }
}
