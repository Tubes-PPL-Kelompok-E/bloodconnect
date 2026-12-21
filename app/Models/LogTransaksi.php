<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Log transaksi tambah-saja (append-only). Dibuat lewat LogTransaksi::catat().
 * Ubah/hapus ditolak di level model, dan di PostgreSQL juga oleh trigger basis data.
 */
class LogTransaksi extends Model
{
    protected $table = 'log_transaksi';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'nama_pengguna', 'aksi', 'entitas_tipe', 'entitas_id',
        'ringkasan', 'nilai_lama', 'nilai_baru', 'ip_address', 'created_at',
    ];

    protected function casts(): array
    {
        return ['nilai_lama' => 'array', 'nilai_baru' => 'array', 'created_at' => 'datetime'];
    }

    public const AKSI = [
        'kantong_masuk'        => 'Kantong masuk',
        'kantong_diubah'       => 'Data kantong diubah',
        'kantong_dihapus'      => 'Kantong dihapus',
        'donasi_dicatat'       => 'Donasi dicatat',
        'donasi_diubah'        => 'Donasi diubah',
        'donasi_dihapus'       => 'Donasi dihapus',
        'kegiatan_diubah'      => 'Kegiatan donor diubah',
        'pendaftaran_dibatalkan' => 'Pendaftaran kegiatan dibatalkan',
        'kantong_keluar'       => 'Kantong keluar (dikirim ke RS)',
        'uji_saring'           => 'Uji saring',
        'kantong_kedaluwarsa'  => 'Kantong kedaluwarsa',
        'kantong_dimusnahkan'  => 'Kantong dimusnahkan',
        'pendaftaran_kegiatan' => 'Pendaftaran kegiatan donor',
        'batas_minimum_diubah' => 'Batas minimum stok diubah',
        'pendonor_diubah'      => 'Data pendonor diubah',
        'pemeriksaan_donor'    => 'Pemeriksaan pra-donor',
        'lokasi_diubah'        => 'Lokasi penyimpanan diubah',
        'permintaan_diajukan'  => 'Permintaan diajukan',
        'permintaan_ditolak'   => 'Permintaan ditolak',
        'permintaan_dibatalkan' => 'Permintaan dibatalkan RS',
        'permintaan_diterima'  => 'Penerimaan dikonfirmasi',
        'permintaan_diubah'    => 'Permintaan diubah',
        'permintaan_sebagian'  => 'Alokasi sebagian',
        'penerimaan_bermasalah' => 'Penerimaan dilaporkan bermasalah',
        'suhu_di_luar_rentang' => 'Suhu cold box di luar rentang',
        'panggilan_dikirim'    => 'Panggilan pendonor dikirim',
        'panggilan_direspons'  => 'Panggilan pendonor direspons',
        'panggilan_ditarik'    => 'Panggilan pendonor ditarik',
        'laporan_diekspor'     => 'Laporan diekspor',
        'log_diekspor'         => 'Log audit diekspor',
        'catatan_tinjauan'     => 'Catatan tinjauan ditambahkan',
        'backup_dibuat'        => 'Backup basis data dibuat',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log transaksi bersifat tambah-saja dan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Log transaksi bersifat tambah-saja dan tidak dapat dihapus.'));
    }

    /**
     * Catat satu transaksi.
     *
     * @param  array{lama?:array,baru?:array,waktu?:\DateTimeInterface|string,user?:?User}  $opsi
     */
    public static function catat(string $aksi, string $entitasTipe, ?int $entitasId, string $ringkasan, array $opsi = []): self
    {
        $user = array_key_exists('user', $opsi) ? $opsi['user'] : auth()->user();

        return static::create([
            'user_id'       => $user?->id,
            'nama_pengguna' => $user?->name,
            'aksi'          => $aksi,
            'entitas_tipe'  => $entitasTipe,
            'entitas_id'    => $entitasId,
            'ringkasan'     => mb_substr($ringkasan, 0, 255),
            'nilai_lama'    => $opsi['lama'] ?? null,
            'nilai_baru'    => $opsi['baru'] ?? null,
            'ip_address'    => app()->runningInConsole() ? null : request()->ip(),
            'created_at'    => $opsi['waktu'] ?? now(),
        ]);
    }

    public function catatanTinjauan(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CatatanTinjauan::class, 'log_id')->orderBy('id');
    }

    public const ENTITAS = [
        'kantong' => 'Kantong darah', 'permintaan' => 'Permintaan', 'panggilan' => 'Panggilan',
        'kegiatan' => 'Kegiatan donor', 'pendonor' => 'Pendonor', 'laporan' => 'Laporan',
        'lokasi' => 'Lokasi penyimpanan', 'batas_minimum' => 'Batas minimum', 'sistem' => 'Sistem', 'log' => 'Log audit',
    ];

    public function labelAksi(): string
    {
        return self::AKSI[$this->aksi] ?? $this->aksi;
    }
}
