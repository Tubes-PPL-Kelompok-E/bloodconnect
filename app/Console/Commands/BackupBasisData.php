<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupBasisData extends Command
{
    protected $signature = 'bloodconnect:backup';

    protected $description = 'Buat backup basis data (PostgreSQL/MySQL/SQLite) ke storage/app/private/backups';

    public function handle(BackupService $backup): int
    {
        try {
            $nama = $backup->buat(null, 'terjadwal/CLI');
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backup dibuat: $nama");

        return self::SUCCESS;
    }
}
