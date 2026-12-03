<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Catatan tinjauan atas satu entri log. Tambah-saja: tidak dapat diubah atau dihapus. */
class CatatanTinjauan extends Model
{
    protected $table = 'catatan_tinjauan';

    public $timestamps = false;

    protected $fillable = ['log_id', 'user_id', 'nama_pengguna', 'catatan', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Catatan tinjauan bersifat tambah-saja dan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Catatan tinjauan bersifat tambah-saja dan tidak dapat dihapus.'));
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(LogTransaksi::class, 'log_id');
    }
}
