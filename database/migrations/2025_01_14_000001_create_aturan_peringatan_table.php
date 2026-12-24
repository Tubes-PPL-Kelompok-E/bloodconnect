<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-16: penyimpanan aturan peringatan otomatis (jenis, ambang, penerima).
 *
 *  - jenis        : stok_kritis (ambang = persen dari batas minimum) atau kedaluwarsa (ambang = hari sisa masa simpan)
 *  - penerima_id  : null = semua Petugas Bank Darah; terisi = satu akun Petugas Bank Darah tertentu
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aturan_peringatan', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20);
            $table->unsignedSmallInteger('ambang');
            $table->foreignId('penerima_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['jenis', 'ambang']);
        });

        // Aturan bawaan agar perilaku scheduler sebelum PBI-16 tetap sama pada instalasi yang sudah berjalan:
        // stok di bawah batas minimum (100%) dan sisa masa simpan kurang dari ambang config (bawaan 7 hari).
        DB::table('aturan_peringatan')->insert([
            ['jenis' => 'stok_kritis', 'ambang' => 100, 'created_at' => now(), 'updated_at' => now()],
            ['jenis' => 'kedaluwarsa', 'ambang' => (int) config('bloodconnect.ambang_kedaluwarsa_hari', 7), 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('aturan_peringatan');
    }
};
