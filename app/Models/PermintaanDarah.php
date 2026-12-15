<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PermintaanDarah extends Model
{
    protected $table = 'permintaan_darah';

    protected $fillable = [
        'nomor_permintaan',
        'instansi_id',
        'nama_rs',
        'pemohon_id',
        'golongan',
        'rhesus',
        'komponen',
        'jumlah_diminta',
        'jumlah_dialokasikan',
        'urgensi',
        'nama_pasien',
        'diagnosa',
        'catatan_rs',
        'status',
        'alasan_penolakan',
        'catatan_pmi',
        'diproses_oleh',
        'diproses_pada',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_diminta'      => 'integer',
            'jumlah_dialokasikan' => 'integer',
            'diproses_pada'       => 'datetime',
        ];
    }

    public const GOLONGAN = ['A', 'B', 'AB', 'O'];

    public const RHESUS = [
        'pos' => '+',
        'neg' => '-',
    ];

    public const KOMPONEN = [
        'prc' => 'PRC (Packed Red Cells)',
        'wb'  => 'WB (Whole Blood)',
        'tc'  => 'TC (Thrombocyte Concentrate)',
        'ffp' => 'FFP (Fresh Frozen Plasma)',
    ];

    public const URGENSI = [
        'normal'  => 'Normal',
        'segera'  => 'Segera',
        'darurat' => 'Darurat',
    ];

    public const STATUS = [
        'menunggu'   => 'Menunggu Verifikasi',
        'disetujui'  => 'Disetujui & Dialokasikan',
        'ditolak'    => 'Ditolak',
        'dibatalkan' => 'Dibatalkan RS',
    ];

    /** Nomor unik: REQ-YYYYMMDD-0001 */
    public static function generateNomor(): string
    {
        $prefix = 'REQ-' . now()->format('Ymd') . '-';
        $urut = static::where('nomor_permintaan', 'like', $prefix . '%')->count() + 1;

        do {
            $nomor = sprintf('%s%04d', $prefix, $urut++);
        } while (static::where('nomor_permintaan', $nomor)->exists());

        return $nomor;
    }

    public function golonganLengkap(): string
    {
        return $this->golongan . ' (' . ($this->rhesus === 'pos' ? '+' : '-') . ')';
    }

    public function labelKomponen(): string
    {
        return self::KOMPONEN[$this->komponen] ?? strtoupper($this->komponen);
    }

    public function labelUrgensi(): string
    {
        return self::URGENSI[$this->urgensi] ?? ucfirst($this->urgensi);
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->status] ?? ucfirst($this->status);
    }

    public function isMenunggu(): bool
    {
        return $this->status === 'menunggu';
    }

    public function isDisetujui(): bool
    {
        return $this->status === 'disetujui';
    }

    public function isAlokasiSebagian(): bool
    {
        return $this->status === 'disetujui' && $this->jumlah_dialokasikan < $this->jumlah_diminta;
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class, 'instansi_id');
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pemohon_id')->withTrashed();
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh')->withTrashed();
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(AlokasiPermintaan::class, 'permintaan_id')->orderBy('id');
    }

    public function untukLog(): array
    {
        return [
            'nomor_permintaan'    => $this->nomor_permintaan,
            'nama_rs'             => $this->nama_rs,
            'golongan'            => $this->golongan,
            'rhesus'              => $this->rhesus,
            'komponen'            => $this->komponen,
            'jumlah_diminta'      => $this->jumlah_diminta,
            'jumlah_dialokasikan' => $this->jumlah_dialokasikan,
            'urgensi'             => $this->urgensi,
            'status'              => $this->status,
        ];
    }
}
