<?php

namespace App\Services;

use App\Models\LogTransaksi;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backup dan pemulihan basis data PostgreSQL memakai pg_dump / pg_restore.
 * Berkas disimpan di storage/app/private/backups (disk lokal, tidak dapat diakses publik).
 */
class BackupService
{
    public const DIR = 'backups';

    /** @return string nama berkas backup yang dibuat */
    public function buat(?\App\Models\User $oleh = null, string $sumber = 'manual'): string
    {
        $this->pastikanPgsql();
        Storage::disk('local')->makeDirectory(self::DIR);
        $nama = 'bloodconnect-' . now()->format('Ymd-His') . '.dump';
        $path = Storage::disk('local')->path(self::DIR . '/' . $nama);

        $c = config('database.connections.pgsql');
        $proses = $this->proses([
            $this->biner('pg_dump'), '--format=custom', '--no-owner', '--no-privileges',
            '-h', (string) $c['host'], '-p', (string) $c['port'], '-U', (string) $c['username'], '-f', $path, (string) $c['database'],
        ], (string) $c['password']);
        $proses->run();

        if (! $proses->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
            @unlink($path);
            throw new RuntimeException('Backup gagal: ' . trim($proses->getErrorOutput() ?: 'pg_dump tidak menghasilkan berkas.'));
        }

        LogTransaksi::catat('backup_dibuat', 'sistem', null, "Backup basis data dibuat: $nama ($sumber, " . $this->ukuran(filesize($path)) . ').',
            ['baru' => ['berkas' => $nama, 'ukuran' => filesize($path), 'sumber' => $sumber], 'user' => $oleh]);

        $this->bersihkan();

        return $nama;
    }

    /** Pulihkan basis data dari berkas backup. MENIMPA seluruh data saat ini. */
    public function pulihkan(string $nama): void
    {
        $this->pastikanPgsql();
        $path = $this->path($nama);
        $c = config('database.connections.pgsql');

        $proses = $this->proses([
            $this->biner('pg_restore'), '--clean', '--if-exists', '--no-owner', '--no-privileges', '--exit-on-error',
            '-h', (string) $c['host'], '-p', (string) $c['port'], '-U', (string) $c['username'], '-d', (string) $c['database'], $path,
        ], (string) $c['password']);
        $proses->setTimeout(600)->run();

        if (! $proses->isSuccessful()) {
            throw new RuntimeException('Pemulihan gagal: ' . trim($proses->getErrorOutput()));
        }
    }

    /** @return array<int,array{nama:string,ukuran:string,waktu:\Illuminate\Support\Carbon}> terbaru lebih dulu */
    public function daftar(): array
    {
        $disk = Storage::disk('local');
        $hasil = [];
        foreach ($disk->files(self::DIR) as $f) {
            if (str_ends_with($f, '.dump')) {
                $hasil[] = ['nama' => basename($f), 'ukuran' => $this->ukuran($disk->size($f)), 'waktu' => \Illuminate\Support\Carbon::createFromTimestamp($disk->lastModified($f))];
            }
        }
        usort($hasil, fn ($a, $b) => strcmp($b['nama'], $a['nama']));

        return $hasil;
    }

    /** Path absolut berkas backup; nama dibatasi pola aman agar tidak bisa keluar dari folder backup. */
    public function path(string $nama): string
    {
        if (! preg_match('/^bloodconnect-\d{8}-\d{6}\.dump$/', $nama) || ! Storage::disk('local')->exists(self::DIR . '/' . $nama)) {
            throw new RuntimeException("Berkas backup \"$nama\" tidak ditemukan.");
        }

        return Storage::disk('local')->path(self::DIR . '/' . $nama);
    }

    /** Simpan hanya N backup terbaru (config bloodconnect.backup.simpan). */
    public function bersihkan(): void
    {
        $simpan = (int) config('bloodconnect.backup.simpan', 14);
        foreach (array_slice($this->daftar(), $simpan) as $lama) {
            Storage::disk('local')->delete(self::DIR . '/' . $lama['nama']);
        }
    }

    private function pastikanPgsql(): void
    {
        if (config('database.default') !== 'pgsql') {
            throw new RuntimeException('Backup hanya didukung untuk koneksi PostgreSQL (DB_CONNECTION=pgsql).');
        }
    }

    private function biner(string $nama): string
    {
        $dir = config('bloodconnect.backup.pg_bin');

        return $dir ? rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $nama . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '') : $nama;
    }

    private function proses(array $cmd, string $password): Process
    {
        return new Process($cmd, null, ['PGPASSWORD' => $password], null, 300);
    }

    private function ukuran(int $b): string
    {
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
