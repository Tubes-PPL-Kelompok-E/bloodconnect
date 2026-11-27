<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ERD: PANGGILAN_PENDONOR
        Schema::create('panggilan_pendonor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pendonor_id')->constrained('pendonor')->cascadeOnDelete();
            $table->enum('golongan', ['A', 'B', 'AB', 'O']);
            $table->enum('rhesus', ['pos', 'neg']);
            $table->text('pesan');
            $table->enum('status', ['terkirim', 'bersedia', 'tidak_bersedia', 'ditarik'])->default('terkirim');
            $table->dateTime('dikirim_pada');
            $table->dateTime('direspons_pada')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pendonor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panggilan_pendonor');
    }
};
