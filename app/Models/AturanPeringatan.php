<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** PBI-16: aturan peringatan otomatis yang dibaca scheduler `bloodconnect:cek-peringatan`. */
class AturanPeringatan extends Model
{
    protected $table = 'aturan_peringatan';

    public const STOK_KRITIS = 'stok_kritis';
    public const KEDALUWARSA = 'kedaluwarsa';

    public const JENIS = [
        self::STOK_KRITIS => 'Stok kritis',
        self::KEDALUWARSA => 'Kantong hampir kedaluwarsa',
    ];

    /** Arti dan satuan ambang untuk tiap jenis. */
    public const SATUAN = [
        self::STOK_KRITIS => '% dari batas minimum',
        self::KEDALUWARSA => 'hari sisa masa simpan',
    ];

    /** Rentang ambang yang diizinkan: [minimum, maksimum]. */
    public const RENTANG = [
        self::STOK_KRITIS => [1, 500],
        self::KEDALUWARSA => [1, 365],
    ];

    protected $fillable = ['jenis', 'ambang', 'penerima_id', 'dibuat_oleh'];

    protected function casts(): array
    {
        return ['ambang' => 'integer'];
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penerima_id')->withTrashed();
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(RiwayatPeringatan::class, 'aturan_id');
    }

    public function labelJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    public function satuan(): string
    {
        return self::SATUAN[$this->jenis] ?? '';
    }

    /** Aturan lain dengan jenis, ambang, dan penerima yang sama (mencegah aturan ganda). */
    public static function kembar(string $jenis, int $ambang, ?int $penerimaId, ?int $kecualiId = null): bool
    {
        return static::where('jenis', $jenis)
            ->where('ambang', $ambang)
            ->when($penerimaId === null, fn ($q) => $q->whereNull('penerima_id'), fn ($q) => $q->where('penerima_id', $penerimaId))
            ->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))
            ->exists();
    }
}
