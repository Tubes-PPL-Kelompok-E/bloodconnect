<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** PBI-16: catatan peringatan yang pernah terpicu (tambah-saja). */
class RiwayatPeringatan extends Model
{
    protected $table = 'riwayat_peringatan';

    public $timestamps = false;

    protected $fillable = ['aturan_id', 'jenis', 'ambang', 'judul', 'pesan', 'jumlah_penerima', 'kunci', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'ambang' => 'integer', 'jumlah_penerima' => 'integer'];
    }

    public function aturan(): BelongsTo
    {
        return $this->belongsTo(AturanPeringatan::class, 'aturan_id');
    }

    /**
     * Catat satu kejadian; kejadian dengan kunci yang sama tidak dicatat dua kali.
     */
    public static function catat(AturanPeringatan $aturan, string $kunci, string $judul, string $pesan, int $jumlahPenerima): self
    {
        return static::createOrFirst(['kunci' => $kunci], [
            'aturan_id'       => $aturan->id,
            'jenis'           => $aturan->jenis,
            'ambang'          => $aturan->ambang,
            'judul'           => mb_substr($judul, 0, 255),
            'pesan'           => $pesan,
            'jumlah_penerima' => $jumlahPenerima,
            'created_at'      => now(),
        ]);
    }

    public function labelJenis(): string
    {
        return AturanPeringatan::JENIS[$this->jenis] ?? $this->jenis;
    }
}
