<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Status reserved (dialokasikan) dan terpakai dipakai alokasi FEFO dan konfirmasi penerimaan permintaan darah. */
    public function up(): void
    {
        DB::statement('alter table kantong_darah drop constraint if exists kantong_darah_status_check');
        DB::statement("alter table kantong_darah add constraint kantong_darah_status_check check (status in ('karantina','ready','reserved','ditahan','kedaluwarsa','terpakai','dimusnahkan'))");
    }

    public function down(): void
    {
        DB::statement("update kantong_darah set status = 'ready' where status = 'reserved'");
        DB::statement("update kantong_darah set status = 'dimusnahkan' where status = 'terpakai'");
        DB::statement('alter table kantong_darah drop constraint if exists kantong_darah_status_check');
        DB::statement("alter table kantong_darah add constraint kantong_darah_status_check check (status in ('karantina','ready','ditahan','kedaluwarsa','dimusnahkan'))");
    }
};