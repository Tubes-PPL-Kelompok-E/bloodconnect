<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlokasiPermintaan extends Model
{
    protected $table = 'alokasi_permintaan';

    protected $fillable = [
        'permintaan_id',
        'kantong_id',
        'lokasi_asal',
        'dialokasikan_oleh',
        'dialokasikan_pada',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'dialokasikan_pada' => 'datetime',
        ];
    }

    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(PermintaanDarah::class, 'permintaan_id');
    }

    public function kantong(): BelongsTo
    {
        return $this->belongsTo(KantongDarah::class, 'kantong_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dialokasikan_oleh')->withTrashed();
    }
}
