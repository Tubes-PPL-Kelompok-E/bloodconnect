<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-15: penyimpanan permintaan darah rumah sakit dan detail alokasi kantong (FEFO).
 * Kolom `kantong_id` pada `alokasi_permintaan` bersifat UNIQUE sehingga satu kantong
 * tidak mungkin teralokasi ke dua permintaan secara bersamaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permintaan_darah', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_permintaan', 40)->unique();
            $table->foreignId('instansi_id')->nullable()->constrained('instansi')->nullOnDelete();
            $table->string('nama_rs', 150);
            $table->foreignId('pemohon_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('golongan', ['A', 'B', 'AB', 'O']);
            $table->enum('rhesus', ['pos', 'neg']);
            $table->enum('komponen', ['prc', 'wb', 'tc', 'ffp']);
            $table->unsignedSmallInteger('jumlah_diminta');
            $table->unsignedSmallInteger('jumlah_dialokasikan')->default(0);
            $table->string('urgensi', 20)->default('normal'); // normal, segera, darurat
            $table->string('nama_pasien', 120)->nullable();
            $table->string('diagnosa', 255)->nullable();
            $table->text('catatan_rs')->nullable();
            $table->string('status', 20)->default('menunggu'); // menunggu, disetujui, ditolak, dibatalkan
            $table->text('alasan_penolakan')->nullable();
            $table->text('catatan_pmi')->nullable();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diproses_pada')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['golongan', 'rhesus', 'komponen']);
        });

        Schema::create('alokasi_permintaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permintaan_id')->constrained('permintaan_darah')->cascadeOnDelete();
            $table->foreignId('kantong_id')->unique()->constrained('kantong_darah')->restrictOnDelete();
            $table->string('lokasi_asal', 100)->nullable();
            $table->foreignId('dialokasikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dialokasikan_pada');
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->index('permintaan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alokasi_permintaan');
        Schema::dropIfExists('permintaan_darah');
    }
};
