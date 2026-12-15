<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailAlokasiDarah extends Model
{
    protected $table = 'detail_alokasi_darah';
    protected $fillable = ['permintaan_id', 'kantong_id', 'volume_dialokasikan', 'dialokasikan_oleh'];
    protected function casts(): array { return ['volume_dialokasikan' => 'integer']; }
    public function permintaan(): BelongsTo { return $this->belongsTo(PermintaanDarah::class, 'permintaan_id'); }
    public function kantong(): BelongsTo { return $this->belongsTo(KantongDarah::class, 'kantong_id'); }
}
