<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-15: menambahkan dukungan status 'reserved' pada tabel kantong_darah
 * agar kompatibel di SQLite, PostgreSQL, dan MySQL tanpa kendala CHECK enum lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kantong_darah', function (Blueprint $table) {
            $table->string('status', 20)->default('karantina')->change();
        });
    }

    public function down(): void
    {
        Schema::table('kantong_darah', function (Blueprint $table) {
            $table->string('status', 20)->default('karantina')->change();
        });
    }
};
