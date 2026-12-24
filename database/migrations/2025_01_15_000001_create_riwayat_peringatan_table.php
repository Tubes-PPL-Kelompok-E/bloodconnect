<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-16: riwayat peringatan yang terpicu oleh scheduler.
 * Satu baris = satu kejadian (aturan + sasaran + hari). Kolom `kunci` unik sehingga kejadian yang sama
 * tidak tercatat dua kali. Riwayat tetap ada walaupun aturannya sudah dihapus (aturan_id menjadi null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_peringatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aturan_id')->nullable()->constrained('aturan_peringatan')->nullOnDelete();
            $table->string('jenis', 20);
            $table->unsignedSmallInteger('ambang');
            $table->string('judul');
            $table->text('pesan');
            $table->unsignedSmallInteger('jumlah_penerima')->default(0);
            $table->string('kunci')->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_peringatan');
    }
};
