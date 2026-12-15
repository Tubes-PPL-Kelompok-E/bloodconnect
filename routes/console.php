<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tandai kantong kedaluwarsa tiap jam (saat pengembangan: "php artisan schedule:work")
Schedule::command('bloodconnect:tandai-kedaluwarsa')->hourly()->withoutOverlapping();

// Peringatan otomatis sesuai aturan di menu Aturan Peringatan (PBI-16): stok kritis dan kantong hampir kedaluwarsa
Schedule::command('bloodconnect:cek-peringatan')->hourly()->withoutOverlapping();

Schedule::command('kantong:tandai-kedaluwarsa')
    ->dailyAt('00:05')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Backup basis data harian (PBI-23)
Schedule::command('bloodconnect:backup')->dailyAt('01:00')->withoutOverlapping();