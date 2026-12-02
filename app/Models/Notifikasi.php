<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $fillable = ['user_id', 'jenis', 'judul', 'pesan', 'url', 'kunci_unik', 'dibaca_pada'];

    protected function casts(): array
    {
        return ['dibaca_pada' => 'datetime'];
    }

    public const JENIS = [
        'stok_kritis' => 'Stok Kritis',
        'kedaluwarsa' => 'Kedaluwarsa',
        'permintaan'  => 'Permintaan',
        'panggilan'   => 'Panggilan',
        'respons'     => 'Respons',
        'peringatan'  => 'Peringatan',
        'sistem'      => 'Sistem',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeBelumDibaca(Builder $query): Builder
    {
        return $query->whereNull('dibaca_pada');
    }

    public function sudahDibaca(): bool
    {
        return $this->dibaca_pada !== null;
    }
}
