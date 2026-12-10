<?php

namespace App\Console\Commands;

use App\Models\AturanPeringatan;
use App\Models\RiwayatPeringatan;
use App\Services\NotifikasiService;
use App\Services\StokService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Pengecekan berkala oleh scheduler (PBI-16).
 *  1. Kantong Ready/Karantina yang lewat tanggal kedaluwarsa -> status Kedaluwarsa (keluar dari stok siap)
 *  2. Untuk setiap aturan "stok_kritis": stok siap per golongan dibandingkan dengan batas minimum x ambang%
 *     -> notifikasi ke penerima aturan (maks. 1x per hari per golongan per aturan)
 *  3. Untuk setiap aturan "kedaluwarsa": kantong Ready dengan sisa masa simpan kurang dari ambang (hari)
 *     -> notifikasi FEFO Alert ke penerima aturan (1x per kantong per aturan)
 * Setiap peringatan yang terkirim dicatat di riwayat peringatan. Aman dijalankan berulang:
 * kunci unik pada notifikasi dan riwayat mencegah duplikat.
 */
class CekPeringatanStok extends Command
{
    protected $signature = 'bloodconnect:cek-peringatan';

    protected $description = 'Tandai kantong kedaluwarsa lalu kirim peringatan sesuai aturan peringatan (stok kritis / hampir kedaluwarsa).';

    public function handle(StokService $stok, NotifikasiService $notifikasi): int
    {
        // 1. Kantong kedaluwarsa (perintah yang sama dengan jadwal tersendiri; aman dijalankan berulang)
        $this->callSilently('bloodconnect:tandai-kedaluwarsa');

        $baru = 0;
        foreach (AturanPeringatan::orderBy('id')->get() as $aturan) {
            $penerima = $notifikasi->penerimaAturan($aturan);
            if ($penerima->isEmpty()) {
                continue;
            }

            $baru += match ($aturan->jenis) {
                AturanPeringatan::STOK_KRITIS => $this->cekStokKritis($aturan, $penerima, $stok, $notifikasi),
                AturanPeringatan::KEDALUWARSA => $this->cekKedaluwarsa($aturan, $penerima, $stok, $notifikasi),
                default => 0,
            };
        }

        $this->info("Selesai: {$baru} notifikasi baru.");

        return self::SUCCESS;
    }

    /** Stok siap di bawah (batas minimum x ambang%) -> peringatan, sekali per hari per golongan. */
    private function cekStokKritis(AturanPeringatan $aturan, Collection $penerima, StokService $stok, NotifikasiService $notifikasi): int
    {
        $baru = 0;
        $hari = today()->toDateString();

        foreach ($stok->perGolongan(null, $aturan->ambang) as $baris) {
            if (! $baris['kritis']) {
                continue;
            }

            $judul = "Stok kritis: golongan {$baris['label']}";
            $syarat = $aturan->ambang === 100
                ? "batas minimum {$baris['minimum']}"
                : "batas minimum {$baris['minimum']}, aturan peringatan {$aturan->ambang}%";
            $pesan = "Stok siap golongan {$baris['label']} tinggal {$baris['jumlah']} kantong ({$syarat}). Pertimbangkan memanggil pendonor.";
            $kunci = "stok_kritis:{$aturan->id}:{$baris['golongan']}|{$baris['rhesus']}:{$hari}";

            // Halaman panggilan pendonor (bila fitur itu ada) menerima golongan + rhesus; selain itu ke dashboard stok
            $url = Route::has('admin.panggilan')
                ? route('admin.panggilan', ['golongan' => $baris['golongan'], 'rhesus' => $baris['rhesus']])
                : route('admin.dashboard');

            $baru += $this->kirim($aturan, $penerima, $notifikasi, 'stok_kritis', $judul, $pesan, $url, $kunci);
        }

        return $baru;
    }

    /** Kantong Ready dengan sisa masa simpan di bawah ambang hari -> FEFO Alert, sekali per kantong. */
    private function cekKedaluwarsa(AturanPeringatan $aturan, Collection $penerima, StokService $stok, NotifikasiService $notifikasi): int
    {
        $baru = 0;

        foreach ($stok->queryAlertKedaluwarsa($aturan->ambang)->get() as $k) {
            $judul = "Segera kedaluwarsa: {$k->kode_batch}";
            $pesan = "Kantong {$k->kode_batch} ({$k->golonganLengkap()} " . strtoupper($k->komponen) . ") kedaluwarsa dalam {$k->sisaHari()} hari (< {$aturan->ambang} hari). Prioritaskan distribusi (FEFO).";
            $kunci = "kedaluwarsa:{$aturan->id}:{$k->id}";

            $baru += $this->kirim($aturan, $penerima, $notifikasi, 'kedaluwarsa', $judul, $pesan, route('admin.stok'), $kunci);
        }

        return $baru;
    }

    /** Kirim ke semua penerima aturan; bila ada notifikasi baru, catat satu baris riwayat. */
    private function kirim(AturanPeringatan $aturan, Collection $penerima, NotifikasiService $notifikasi, string $jenis, string $judul, string $pesan, string $url, string $kunci): int
    {
        $dibuat = $notifikasi->kirim($penerima, $jenis, $judul, $pesan, $url, $kunci);

        if ($dibuat > 0) {
            RiwayatPeringatan::catat($aturan, $kunci, $judul, $pesan, $dibuat);
        }

        return $dibuat;
    }
}
