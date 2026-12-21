<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan transaksi darah (kantong masuk, uji saring, kedaluwarsa, pemusnahan, dst). Tambah-saja; juga sumber laporan bulanan.
        Schema::create('log_transaksi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();   // tanpa FK agar log tidak ikut berubah
            $table->string('nama_pengguna', 100)->nullable();
            $table->string('aksi', 40);
            $table->string('entitas_tipe', 40);
            $table->unsignedBigInteger('entitas_id')->nullable();
            $table->string('ringkasan', 255);
            $table->json('nilai_lama')->nullable();
            $table->json('nilai_baru')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['aksi', 'created_at']);
            $table->index(['entitas_tipe', 'entitas_id']);
        });

        // Di PostgreSQL, sifat tambah-saja dijaga langsung oleh basis data lewat trigger.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION log_transaksi_tambah_saja() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'log_transaksi bersifat tambah-saja (append-only): % tidak diizinkan', TG_OP;
                END;
                $$ LANGUAGE plpgsql;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER log_transaksi_tambah_saja
                BEFORE UPDATE OR DELETE ON log_transaksi
                FOR EACH ROW EXECUTE FUNCTION log_transaksi_tambah_saja();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS log_transaksi_tambah_saja ON log_transaksi');
            DB::unprepared('DROP FUNCTION IF EXISTS log_transaksi_tambah_saja()');
        }
        Schema::dropIfExists('log_transaksi');
    }
};
