<?php

namespace App\Services;

use App\Models\LogTransaksi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backup dan pemulihan basis data untuk PostgreSQL (pg_dump/pg_restore),
 * MySQL/MariaDB (mysqldump/mysql), dan SQLite (VACUUM INTO / salinan berkas aman).
 * Berkas disimpan di storage/app/private/backups (disk lokal, tidak dapat diakses publik).
 */
class BackupService
{
    public const DIR = 'backups';

    /** @return string nama berkas backup yang dibuat */
    public function buat(?\App\Models\User $oleh = null, string $sumber = 'manual'): string
    {
        $koneksi = $this->koneksiAktif();
        $driver = $this->driver($koneksi);
        Storage::disk('local')->makeDirectory(self::DIR);

        $ekstensi = match ($driver) {
            'pgsql' => 'dump',
            'mysql', 'mariadb' => 'sql',
            'sqlite' => 'sqlite',
        };

        $nama = 'bloodconnect-' . now()->format('Ymd-His') . '.' . $ekstensi;
        $path = Storage::disk('local')->path(self::DIR . '/' . $nama);

        match ($driver) {
            'pgsql' => $this->backupPgsql($koneksi, $path),
            'mysql', 'mariadb' => $this->backupMysql($koneksi, $path),
            'sqlite' => $this->backupSqlite($koneksi, $path),
        };

        if (! is_file($path) || filesize($path) === 0) {
            @unlink($path);
            throw new RuntimeException('Backup gagal: berkas backup tidak terbentuk atau kosong.');
        }

        $ukuranByte = filesize($path);

        LogTransaksi::catat(
            'backup_dibuat',
            'sistem',
            null,
            "Backup basis data dibuat: $nama ($sumber, " . $this->ukuran($ukuranByte) . ').',
            [
                'baru' => [
                    'berkas' => $nama,
                    'driver' => $driver,
                    'ukuran' => $ukuranByte,
                    'sumber' => $sumber,
                ],
                'user' => $oleh,
            ]
        );

        $this->bersihkan();

        return $nama;
    }

    /** Pulihkan basis data dari berkas backup. MENIMPA seluruh data saat ini. */
    public function pulihkan(string $nama): void
    {
        $koneksi = $this->koneksiAktif();
        $driver = $this->driver($koneksi);
        $path = $this->path($nama);

        $ekstensiCocok = match ($driver) {
            'pgsql' => str_ends_with($nama, '.dump'),
            'mysql', 'mariadb' => str_ends_with($nama, '.sql'),
            'sqlite' => str_ends_with($nama, '.sqlite'),
        };

        if (! $ekstensiCocok) {
            throw new RuntimeException("Format berkas \"$nama\" tidak cocok dengan driver basis data aktif ($driver).");
        }

        match ($driver) {
            'pgsql' => $this->pulihkanPgsql($koneksi, $path),
            'mysql', 'mariadb' => $this->pulihkanMysql($koneksi, $path),
            'sqlite' => $this->pulihkanSqlite($koneksi, $path),
        };
    }

    /** @return array<int,array{nama:string,ukuran:string,waktu:Carbon}> terbaru lebih dulu */
    public function daftar(): array
    {
        $disk = Storage::disk('local');
        $hasil = [];

        foreach ($disk->files(self::DIR) as $f) {
            if (preg_match('/^bloodconnect-\d{8}-\d{6}\.(dump|sql|sqlite)$/', basename($f))) {
                $hasil[] = [
                    'nama' => basename($f),
                    'ukuran' => $this->ukuran($disk->size($f)),
                    'waktu' => Carbon::createFromTimestamp($disk->lastModified($f)),
                ];
            }
        }

        usort($hasil, fn ($a, $b) => strcmp($b['nama'], $a['nama']));

        return $hasil;
    }

    /** Path absolut berkas backup; nama dibatasi pola aman agar tidak bisa keluar dari folder backup. */
    public function path(string $nama): string
    {
        if (! preg_match('/^bloodconnect-\d{8}-\d{6}\.(dump|sql|sqlite)$/', $nama) || ! Storage::disk('local')->exists(self::DIR . '/' . $nama)) {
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

    private function koneksiAktif(): string
    {
        return (string) config('database.default');
    }

    private function driver(string $koneksi): string
    {
        $driver = (string) config("database.connections.{$koneksi}.driver");
        if (! in_array($driver, ['pgsql', 'mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Backup belum didukung untuk driver basis data: {$driver}.");
        }

        return $driver;
    }

    private function backupPgsql(string $koneksi, string $path): void
    {
        $c = config("database.connections.{$koneksi}");
        $proses = new Process([
            $this->biner('pg_dump', 'pg_bin'),
            '--format=custom', '--no-owner', '--no-privileges',
            '-h', (string) $c['host'],
            '-p', (string) $c['port'],
            '-U', (string) $c['username'],
            '-f', $path,
            (string) $c['database'],
        ], null, ['PGPASSWORD' => (string) ($c['password'] ?? '')], null, 300);

        $proses->run();
        if (! $proses->isSuccessful()) {
            @unlink($path);
            throw new RuntimeException('Backup PostgreSQL gagal: ' . trim($proses->getErrorOutput() ?: 'pg_dump gagal dijalankan.'));
        }
    }

    private function pulihkanPgsql(string $koneksi, string $path): void
    {
        $c = config("database.connections.{$koneksi}");
        $proses = new Process([
            $this->biner('pg_restore', 'pg_bin'),
            '--clean', '--if-exists', '--no-owner', '--no-privileges', '--exit-on-error',
            '-h', (string) $c['host'],
            '-p', (string) $c['port'],
            '-U', (string) $c['username'],
            '-d', (string) $c['database'],
            $path,
        ], null, ['PGPASSWORD' => (string) ($c['password'] ?? '')], null, 600);

        $proses->run();
        if (! $proses->isSuccessful()) {
            throw new RuntimeException('Pemulihan PostgreSQL gagal: ' . trim($proses->getErrorOutput()));
        }
    }

    private function backupMysql(string $koneksi, string $path): void
    {
        $c = config("database.connections.{$koneksi}");
        $proses = new Process([
            $this->biner('mysqldump', 'mysql_bin'),
            '--single-transaction', '--routines', '--triggers',
            '-h', (string) $c['host'],
            '-P', (string) ($c['port'] ?? 3306),
            '-u', (string) $c['username'],
            '--result-file=' . $path,
            (string) $c['database'],
        ], null, $this->mysqlEnv((string) ($c['password'] ?? '')), null, 300);

        $proses->run();
        if (! $proses->isSuccessful()) {
            @unlink($path);
            throw new RuntimeException('Backup MySQL gagal: ' . trim($proses->getErrorOutput() ?: 'mysqldump gagal dijalankan.'));
        }
    }

    private function pulihkanMysql(string $koneksi, string $path): void
    {
        $c = config("database.connections.{$koneksi}");
        $isi = @file_get_contents($path);
        if ($isi === false) {
            throw new RuntimeException('Gagal membaca berkas SQL backup.');
        }

        $proses = new Process([
            $this->biner('mysql', 'mysql_bin'),
            '-h', (string) $c['host'],
            '-P', (string) ($c['port'] ?? 3306),
            '-u', (string) $c['username'],
            (string) $c['database'],
        ], null, $this->mysqlEnv((string) ($c['password'] ?? '')), $isi, 600);

        $proses->run();
        if (! $proses->isSuccessful()) {
            throw new RuntimeException('Pemulihan MySQL gagal: ' . trim($proses->getErrorOutput()));
        }
    }

    private function backupSqlite(string $koneksi, string $path): void
    {
        $conn = DB::connection($koneksi);
        $dbPath = (string) config("database.connections.{$koneksi}.database");

        // VACUUM INTO menghasilkan salinan konsisten termasuk data di WAL, namun tidak dapat dijalankan di dalam transaksi aktif.
        if ($conn->transactionLevel() === 0) {
            $escaped = str_replace("'", "''", $path);
            $conn->statement("VACUUM INTO '{$escaped}'");

            return;
        }

        if ($dbPath === ':memory:' || ! is_file($dbPath)) {
            throw new RuntimeException('Backup SQLite :memory: tidak dapat dijalankan di dalam transaksi aktif.');
        }

        if (! @copy($dbPath, $path)) {
            throw new RuntimeException('Gagal menyalin berkas basis data SQLite.');
        }
    }

    private function pulihkanSqlite(string $koneksi, string $path): void
    {
        $dbPath = (string) config("database.connections.{$koneksi}.database");
        if ($dbPath === ':memory:' || $dbPath === '') {
            throw new RuntimeException('Pemulihan berkas tidak didukung untuk SQLite :memory:.');
        }

        DB::purge($koneksi);

        // Hapus file sidecar WAL/SHM lama agar SQLite tidak memutar ulang frame lama ke berkas hasil restore.
        @unlink($dbPath . '-wal');
        @unlink($dbPath . '-shm');

        if (! @copy($path, $dbPath)) {
            throw new RuntimeException('Pemulihan SQLite gagal: tidak dapat menimpa berkas basis data.');
        }

        DB::reconnect($koneksi);
    }

    private function biner(string $nama, string $configKey): string
    {
        $dir = config("bloodconnect.backup.{$configKey}");

        return $dir
            ? rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $nama . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '')
            : $nama;
    }

    /** @return array<string,string> */
    private function mysqlEnv(string $password): array
    {
        return $password !== '' ? ['MYSQL_PWD' => $password] : [];
    }

    private function ukuran(int $b): string
    {
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
