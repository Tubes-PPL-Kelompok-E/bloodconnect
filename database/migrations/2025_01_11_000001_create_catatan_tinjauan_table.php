<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan tinjauan atas entri log. Seperti log itu sendiri, bersifat tambah-saja.
        Schema::create('catatan_tinjauan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('log_id')->constrained('log_transaksi');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nama_pengguna', 100)->nullable();
            $table->text('catatan');
            $table->timestamp('created_at')->useCurrent();

            $table->index('log_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION catatan_tinjauan_tambah_saja() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'catatan_tinjauan bersifat tambah-saja (append-only): % tidak diizinkan', TG_OP;
                END;
                $$ LANGUAGE plpgsql;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER catatan_tinjauan_tambah_saja
                BEFORE UPDATE OR DELETE ON catatan_tinjauan
                FOR EACH ROW EXECUTE FUNCTION catatan_tinjauan_tambah_saja();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS catatan_tinjauan_tambah_saja ON catatan_tinjauan');
            DB::unprepared('DROP FUNCTION IF EXISTS catatan_tinjauan_tambah_saja()');
        }
        Schema::dropIfExists('catatan_tinjauan');
    }
};
