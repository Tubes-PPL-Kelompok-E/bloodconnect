<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class PermintaanDarah extends Model
{
    protected $table = 'permintaan_darah';

    protected $fillable = [
        'kode', 'instansi_id', 'nama_pasien', 'ruang', 'no_rm',
        'golongan', 'rhesus', 'komponen', 'jumlah', 'stok_kurang', 'prioritas',
        'status', 'diajukan_pada', 'alasan_penolakan',
        'kurir_nama', 'kurir_kendaraan', 'suhu_cold_box', 'posisi_terakhir',
        'berangkat_pada', 'estimasi_tiba_pada', 'jumlah_dialokasi', 'kondisi_bermasalah', 'catatan_penerimaan',
        'divalidasi_oleh', 'divalidasi_pada', 'selesai_pada', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return [
            'diajukan_pada'   => 'datetime',
            'divalidasi_pada' => 'datetime',
            'selesai_pada'    => 'datetime',
            'berangkat_pada'  => 'datetime',
            'estimasi_tiba_pada' => 'datetime',
            'kondisi_bermasalah' => 'boolean',
            'suhu_cold_box'   => 'decimal:1',
            'stok_kurang'     => 'boolean',
        ];
    }

    public const STATUS = [
        'menunggu'         => 'Menunggu Persetujuan',
        'dalam_perjalanan' => 'Dalam Perjalanan',
        'diterima'         => 'Diterima RS',
        'ditolak'          => 'Ditolak',
        'dibatalkan'       => 'Dibatalkan',
    ];

    public const PRIORITAS = ['cito' => 'CITO / DARURAT', 'rutin' => 'RUTIN / TERENCANA'];

    /** Kode otomatis: REQ-{tahun}-{nomor}, contoh REQ-2026-1001 */
    public static function generateKode(): string
    {
        $tahun = now()->year;
        $awalan = "REQ-{$tahun}-";
        $terakhir = static::where('kode', 'like', $awalan . '%')->orderByRaw('length(kode) desc')->orderByDesc('kode')->value('kode');
        $nomor = $terakhir ? ((int) substr($terakhir, strlen($awalan))) + 1 : 1001;

        return sprintf('REQ-%d-%04d', $tahun, $nomor);
    }

    /** Buat permintaan baru. Bila dua orang menyimpan bersamaan dan kodenya bentrok, dicoba lagi dengan kode berikutnya. */
    public static function buat(array $data): static
    {
        for ($percobaan = 1; ; $percobaan++) {
            try {
                return static::create($data + ['kode' => static::generateKode()]);
            } catch (UniqueConstraintViolationException $e) {
                if ($percobaan >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Ubah hanya bila statusnya masih $dari. Baris dikunci supaya tidak bentrok dengan proses lain
     * (misalnya validasi yang berjalan bersamaan). $sesudah dijalankan dalam transaksi yang sama.
     *
     * @return bool false bila status sudah berubah
     */
    public function ubahJikaStatus(string $dari, array $atribut, ?callable $sesudah = null): bool
    {
        return DB::transaction(function () use ($dari, $atribut, $sesudah) {
            $p = static::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== $dari) {
                return false;
            }

            $p->update($atribut);
            $this->setRawAttributes($p->getAttributes(), true);

            if ($sesudah) {
                $sesudah($this);
            }

            return true;
        });
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class)->withTrashed();
    }

    /** Kantong hasil alokasi FEFO */
    public function kantong(): BelongsToMany
    {
        return $this->belongsToMany(KantongDarah::class, 'permintaan_kantong', 'permintaan_id', 'kantong_id')
            ->withTimestamps();
    }

    public function golonganLengkap(): string
    {
        return $this->golongan . ' (' . ($this->rhesus === 'pos' ? '+' : '-') . ')';
    }

    /** Alokasi sebagian: kantong yang dialokasikan lebih sedikit daripada yang diminta. */
    public function sebagian(): bool
    {
        return $this->jumlah_dialokasi !== null && $this->jumlah_dialokasi < $this->jumlah;
    }

    public function kebutuhanTeks(): string
    {
        return $this->jumlah . ' Kantong ' . strtoupper($this->komponen);
    }

    /** Apakah stok siap PMI kurang dari jumlah yang diminta (dicatat saat diajukan). */
    public static function stokKurang(string $golongan, string $rhesus, string $komponen, int $jumlah): bool
    {
        return KantongDarah::siapPakai()
            ->where('golongan', $golongan)->where('rhesus', $rhesus)->where('komponen', $komponen)
            ->count() < $jumlah;
    }

    /** Suhu cold box di luar rentang aman? Null bila belum ada data suhu. */
    public function suhuDiLuarRentang(): ?bool
    {
        if ($this->suhu_cold_box === null) {
            return null;
        }
        $suhu = (float) $this->suhu_cold_box;

        return $suhu < config('bloodconnect.suhu_aman.min') || $suhu > config('bloodconnect.suhu_aman.maks');
    }

    /**
     * Konfirmasi penerimaan: status permintaan menjadi Diterima dan kantong Terpakai
     * dalam satu transaksi. Hanya berlaku saat statusnya Dalam Perjalanan.
     *
     * @throws \DomainException bila status bukan Dalam Perjalanan
     */
    public function tandaiDiterima(): void
    {
        DB::transaction(function () {
            $p = static::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'dalam_perjalanan') {
                throw new \DomainException('Hanya permintaan yang sedang dalam perjalanan yang dapat dikonfirmasi diterima.');
            }

            $p->kantong()->update(['status' => 'terpakai', 'lokasi_simpan' => "Terpakai {$p->kode}"]);
            $p->update(['status' => 'diterima', 'selesai_pada' => now()]);
            $this->setRawAttributes($p->getAttributes(), true);

            LogTransaksi::catat(
                'permintaan_diterima', 'permintaan', $p->id,
                "Penerimaan {$p->kode} dikonfirmasi; {$p->jumlah} kantong berstatus Terpakai.",
                ['lama' => ['status' => 'dalam_perjalanan'], 'baru' => ['status' => 'diterima']]
            );
        });
    }

        /**
     * Batalkan konfirmasi penerimaan yang salah: status kembali Dalam Perjalanan dan kantong kembali Reserved
     * dalam satu transaksi.
     *
     * @throws \DomainException bila status bukan Diterima
     */
    public function batalkanPenerimaan(): void
    {
        DB::transaction(function () {
            $p = static::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'diterima') {
                throw new \DomainException('Hanya permintaan yang sudah diterima yang konfirmasinya dapat dibatalkan.');
            }

            $p->kantong()->where('kantong_darah.status', 'terpakai')
                ->update(['status' => 'reserved', 'lokasi_simpan' => "Dialokasikan {$p->kode}"]);
            $p->update(['status' => 'dalam_perjalanan', 'selesai_pada' => null, 'kondisi_bermasalah' => false, 'catatan_penerimaan' => null]);
            $this->setRawAttributes($p->getAttributes(), true);

            LogTransaksi::catat(
                'penerimaan_dibatalkan', 'permintaan', $p->id,
                "Konfirmasi penerimaan {$p->kode} dibatalkan; status kembali Dalam Perjalanan.",
                ['lama' => ['status' => 'diterima'], 'baru' => ['status' => 'dalam_perjalanan']]
            );
        });
    }
    
    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status', 'menunggu');
    }
}
