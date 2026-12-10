<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PanggilanPendonor extends Model
{
    protected $table = 'panggilan_pendonor';

    protected $fillable = [
        'pendonor_id', 'golongan', 'rhesus', 'pesan', 'status',
        'dikirim_pada', 'direspons_pada', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return ['dikirim_pada' => 'datetime', 'direspons_pada' => 'datetime'];
    }

    public const STATUS = ['terkirim' => 'Menunggu Respons', 'bersedia' => 'Bersedia', 'tidak_bersedia' => 'Tidak Bersedia', 'ditarik' => 'Ditarik'];

    public function pendonor(): BelongsTo
    {
        return $this->belongsTo(Pendonor::class)->withTrashed();
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh')->withTrashed();
    }

    public function sudahDijawab(): bool
    {
        return $this->status !== 'terkirim';
    }

    public function golonganLengkap(): string
    {
        return $this->golongan . ' (' . ($this->rhesus === 'pos' ? '+' : '-') . ')';
    }
}
