<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class PulihkanBasisData extends Command
{
    protected $signature = 'bloodconnect:restore {berkas? : Nama berkas backup (kosong = daftar backup)} {--force : Lewati konfirmasi}';

    protected $description = 'Pulihkan basis data dari backup. MENIMPA seluruh data saat ini.';

    public function handle(BackupService $backup): int
    {
        $nama = $this->argument('berkas');
        if (! $nama) {
            $daftar = $backup->daftar();
            if (! $daftar) {
                $this->warn('Belum ada backup.');

                return self::SUCCESS;
            }
            $this->table(['Berkas', 'Ukuran', 'Waktu'], array_map(fn ($d) => [$d['nama'], $d['ukuran'], $d['waktu']->format('Y-m-d H:i:s')], $daftar));

            return self::SUCCESS;
        }

        try {
            $backup->path($nama);
            if (! $this->option('force') && ! $this->confirm('Semua data saat ini akan DITIMPA oleh isi backup. Lanjutkan?')) {
                $this->line('Dibatalkan.');

                return self::FAILURE;
            }
            // Jaring pengaman: simpan kondisi saat ini sebelum menimpa.
            $pengaman = $backup->buat(null, 'otomatis sebelum restore');
            $this->line("Backup pengaman: $pengaman");
            $backup->pulihkan($nama);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Basis data dipulihkan dari $nama.");

        return self::SUCCESS;
    }
}
