<?php

namespace App\Services;

use App\Models\AturanPeringatan;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Support\Collection;

class NotifikasiService
{
    /**
     * Kirim notifikasi dalam aplikasi ke satu atau banyak pengguna.
     *
     * Bila $kunciUnik diberikan, notifikasi dengan kunci yang sama tidak dibuat dua kali
     * untuk pengguna yang sama (mencegah duplikat dari scheduler).
     *
     * @param  User|iterable<User>  $penerima
     * @return int jumlah notifikasi yang benar-benar dibuat
     */
    public function kirim($penerima, string $jenis, string $judul, string $pesan, ?string $url = null, ?string $kunciUnik = null): int
    {
        $penerima = $penerima instanceof User ? [$penerima] : $penerima;
        $dibuat = 0;

        foreach ($penerima as $user) {
            $isi = ['jenis' => $jenis, 'judul' => $judul, 'pesan' => $pesan, 'url' => $url];

            if ($kunciUnik === null) {
                Notifikasi::create(['user_id' => $user->id] + $isi);
                $dibuat++;

                continue;
            }

            $notif = Notifikasi::firstOrCreate(['user_id' => $user->id, 'kunci_unik' => $kunciUnik], $isi);
            $dibuat += $notif->wasRecentlyCreated ? 1 : 0;
        }

        return $dibuat;
    }

    /** Semua Petugas Bank Darah (role admin_pmi) yang aktif. */
    public function petugasBankDarah(): Collection
    {
        return User::role('admin_pmi')->get();
    }

    /**
     * Penerima sebuah aturan peringatan (PBI-16): semua Petugas Bank Darah bila penerima tidak dipilih,
     * atau satu akun tertentu. Akun yang sudah dinonaktifkan tidak menerima apa pun.
     */
    public function penerimaAturan(AturanPeringatan $aturan): Collection
    {
        return User::role('admin_pmi')
            ->when($aturan->penerima_id, fn ($q) => $q->whereKey($aturan->penerima_id))
            ->get();
    }
}
