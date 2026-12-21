<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tiap jam: tandai kantong kedaluwarsa lalu kirim peringatan stok kritis dan FEFO (saat pengembangan: "php artisan schedule:work")
Schedule::command('bloodconnect:cek-peringatan')->hourly()->withoutOverlapping();

// Backup basis data harian
Schedule::command('bloodconnect:backup')->dailyAt('01:00')->withoutOverlapping();
