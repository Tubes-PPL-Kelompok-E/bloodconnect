<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ERD: NOTIFIKASI (notifikasi dalam aplikasi)
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('jenis', 30);                    // stok_kritis, kedaluwarsa, permintaan, panggilan, respons, sistem
            $table->string('judul', 150);
            $table->text('pesan');
            $table->string('url')->nullable();
            $table->string('kunci_unik', 120)->nullable();  // mencegah notifikasi ganda dari scheduler
            $table->dateTime('dibaca_pada')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'dibaca_pada']);
            $table->unique(['user_id', 'kunci_unik']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
