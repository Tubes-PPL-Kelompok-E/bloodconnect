<?php

namespace App\Services;

use App\Models\AlokasiPermintaan;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use App\Models\PermintaanDarah;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PBI-15: Layanan pengajuan permintaan darah rumah sakit serta verifikasi
 * dan alokasi kantong darah berbasis FEFO (First Expired, First Out).
 */
class PermintaanDarahService
{
    public function __construct(private NotifikasiService $notifikasi)
    {
    }

    /**
     * Petugas RS mengajukan permintaan darah baru.
     */
    public function buat(User $petugasRs, array $data): PermintaanDarah
    {
        $instansi = $petugasRs->instansiRs();
        $namaRs = $instansi?->nama
            ?? (trim((string) ($data['nama_rs'] ?? '')) ?: ($petugasRs->instansi ?: 'Rumah Sakit'));

        $permintaan = PermintaanDarah::create([
            'nomor_permintaan'    => PermintaanDarah::generateNomor(),
            'instansi_id'         => $instansi?->id,
            'nama_rs'             => $namaRs,
            'pemohon_id'          => $petugasRs->id,
            'golongan'            => $data['golongan'],
            'rhesus'              => $data['rhesus'],
            'komponen'            => $data['komponen'],
            'jumlah_diminta'      => (int) $data['jumlah_diminta'],
            'jumlah_dialokasikan' => 0,
            'urgensi'             => $data['urgensi'] ?? 'normal',
            'nama_pasien'         => $data['nama_pasien'] ?? null,
            'diagnosa'            => $data['diagnosa'] ?? null,
            'catatan_rs'          => $data['catatan_rs'] ?? null,
            'status'              => 'menunggu',
        ]);

        LogTransaksi::catat(
            'permintaan_dibuat',
            'permintaan',
            $permintaan->id,
            "Permintaan {$permintaan->nomor_permintaan} dari {$permintaan->nama_rs} ({$permintaan->jumlah_diminta} kantong {$permintaan->golonganLengkap()} " . strtoupper($permintaan->komponen) . ").",
            ['baru' => $permintaan->untukLog(), 'user' => $petugasRs]
        );

        $prefixUrgensi = $permintaan->urgensi === 'darurat' ? '[DARURAT] ' : ($permintaan->urgensi === 'segera' ? '[SEGERA] ' : '');
        $this->notifikasi->kirim(
            $this->notifikasi->petugasBankDarah(),
            'permintaan_darah',
            "{$prefixUrgensi}Permintaan Darah Baru: {$permintaan->nomor_permintaan}",
            "{$permintaan->nama_rs} meminta {$permintaan->jumlah_diminta} kantong {$permintaan->golonganLengkap()} " . strtoupper($permintaan->komponen) . " (Urgensi: {$permintaan->labelUrgensi()}).",
            route('admin.permintaan.show', $permintaan)
        );

        return $permintaan;
    }

    /**
     * Daftar kantong Ready yang cocok dengan permintaan, diurutkan FEFO (kedaluwarsa terdekat dulu).
     */
    public function kandidatFefo(PermintaanDarah $permintaan, ?int $limit = null): Collection
    {
        return KantongDarah::siapPakai()
            ->where('golongan', $permintaan->golongan)
            ->where('rhesus', $permintaan->rhesus)
            ->where('komponen', $permintaan->komponen)
            ->orderBy('tanggal_kedaluwarsa')
            ->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))
            ->get();
    }

    /**
     * Setujui permintaan dan alokasikan kantong darah sesuai aturan FEFO (otomatis atau pilihan terurut FEFO).
     * Mengunci baris permintaan dan kantong dalam transaksi DB agar tidak terjadi alokasi ganda.
     */
    public function setujuiDanAlokasikan(
        PermintaanDarah $permintaan,
        User $adminPmi,
        ?array $kantongIds = null,
        ?string $catatanPmi = null
    ): PermintaanDarah {
        $hasil = DB::transaction(function () use ($permintaan, $adminPmi, $kantongIds, $catatanPmi) {
            $req = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($req->status !== 'menunggu') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Permintaan ini sudah diproses sebelumnya dan tidak dapat dialokasikan ulang.',
                ]);
            }

            $butuh = (int) $req->jumlah_diminta;
            $dipilihManual = is_array($kantongIds) && count($kantongIds) > 0;

            if ($dipilihManual) {
                $ids = array_values(array_unique(array_map('intval', $kantongIds)));
                if (count($ids) !== $butuh) {
                    throw ValidationException::withMessages([
                        'kantong_ids' => "Jumlah kantong yang dipilih (" . count($ids) . ") harus sama dengan jumlah diminta ({$butuh} kantong).",
                    ]);
                }

                $kandidat = KantongDarah::siapPakai()
                    ->whereIn('id', $ids)
                    ->where('golongan', $req->golongan)
                    ->where('rhesus', $req->rhesus)
                    ->where('komponen', $req->komponen)
                    ->orderBy('tanggal_kedaluwarsa')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($kandidat->count() !== $butuh) {
                    throw ValidationException::withMessages([
                        'kantong_ids' => 'Sebagian kantong yang dipilih tidak lagi berstatus Ready atau tidak sesuai golongan/komponen.',
                    ]);
                }
            } else {
                $kandidat = KantongDarah::siapPakai()
                    ->where('golongan', $req->golongan)
                    ->where('rhesus', $req->rhesus)
                    ->where('komponen', $req->komponen)
                    ->orderBy('tanggal_kedaluwarsa')
                    ->orderBy('id')
                    ->limit($butuh)
                    ->lockForUpdate()
                    ->get();

                if ($kandidat->count() < $butuh) {
                    throw ValidationException::withMessages([
                        'stok' => "Stok Ready tidak mencukupi untuk alokasi penuh ({$kandidat->count()} dari {$butuh} kantong tersedia).",
                    ]);
                }
            }

            $waktu = now();
            foreach ($kandidat as $kantong) {
                AlokasiPermintaan::create([
                    'permintaan_id'     => $req->id,
                    'kantong_id'        => $kantong->id,
                    'dialokasikan_oleh' => $adminPmi->id,
                    'dialokasikan_pada' => $waktu,
                    'catatan'           => $catatanPmi,
                ]);

                $kantong->update([
                    'status'        => 'reserved',
                    'lokasi_simpan' => 'Reserved - ' . $req->nomor_permintaan,
                ]);
            }

            $lama = $req->untukLog();
            $req->update([
                'status'              => 'disetujui',
                'jumlah_dialokasikan' => $kandidat->count(),
                'catatan_pmi'         => $catatanPmi,
                'diproses_oleh'       => $adminPmi->id,
                'diproses_pada'       => $waktu,
            ]);

            $kodeDialokasikan = $kandidat->pluck('kode_batch')->implode(', ');
            LogTransaksi::catat(
                'permintaan_disetujui',
                'permintaan',
                $req->id,
                "Permintaan {$req->nomor_permintaan} disetujui ({$kandidat->count()} kantong FEFO: {$kodeDialokasikan}).",
                ['lama' => $lama, 'baru' => $req->untukLog() + ['kantong' => $kandidat->pluck('kode_batch')->all()], 'user' => $adminPmi]
            );

            return $req->fresh(['alokasi.kantong', 'pemohon']);
        });

        if ($hasil->pemohon) {
            $this->notifikasi->kirim(
                $hasil->pemohon,
                'permintaan_disetujui',
                "Permintaan Disetujui: {$hasil->nomor_permintaan}",
                "{$hasil->jumlah_dialokasikan} kantong {$hasil->golonganLengkap()} " . strtoupper($hasil->komponen) . " telah dialokasikan oleh UTD PMI.",
                route('petugas.permintaan.show', $hasil)
            );
        }

        return $hasil;
    }

    /**
     * Tolak permintaan darah dengan alasan penolakan wajib.
     */
    public function tolak(
        PermintaanDarah $permintaan,
        User $adminPmi,
        string $alasanPenolakan,
        ?string $catatanPmi = null
    ): PermintaanDarah {
        $alasan = trim($alasanPenolakan);
        if ($alasan === '') {
            throw ValidationException::withMessages([
                'alasan_penolakan' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $hasil = DB::transaction(function () use ($permintaan, $adminPmi, $alasan, $catatanPmi) {
            $req = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($req->status !== 'menunggu') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Permintaan ini sudah diproses sebelumnya.',
                ]);
            }

            $lama = $req->untukLog();
            $req->update([
                'status'           => 'ditolak',
                'alasan_penolakan' => $alasan,
                'catatan_pmi'      => $catatanPmi,
                'diproses_oleh'    => $adminPmi->id,
                'diproses_pada'    => now(),
            ]);

            LogTransaksi::catat(
                'permintaan_ditolak',
                'permintaan',
                $req->id,
                "Permintaan {$req->nomor_permintaan} ditolak: {$alasan}",
                ['lama' => $lama, 'baru' => $req->untukLog() + ['alasan_penolakan' => $alasan], 'user' => $adminPmi]
            );

            return $req->fresh(['pemohon']);
        });

        if ($hasil->pemohon) {
            $this->notifikasi->kirim(
                $hasil->pemohon,
                'permintaan_ditolak',
                "Permintaan Ditolak: {$hasil->nomor_permintaan}",
                "Alasan: {$hasil->alasan_penolakan}",
                route('petugas.permintaan.show', $hasil)
            );
        }

        return $hasil;
    }

    /**
     * Petugas RS membatalkan permintaan yang masih menunggu verifikasi.
     */
    public function batalkanOlehRs(PermintaanDarah $permintaan, User $petugasRs): PermintaanDarah
    {
        return DB::transaction(function () use ($permintaan, $petugasRs) {
            $req = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($req->status !== 'menunggu') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Hanya permintaan berstatus Menunggu Verifikasi yang dapat dibatalkan.',
                ]);
            }

            $lama = $req->untukLog();
            $req->update([
                'status'        => 'dibatalkan',
                'diproses_oleh' => $petugasRs->id,
                'diproses_pada' => now(),
            ]);

            LogTransaksi::catat(
                'permintaan_dibatalkan',
                'permintaan',
                $req->id,
                "Permintaan {$req->nomor_permintaan} dibatalkan oleh pihak Rumah Sakit.",
                ['lama' => $lama, 'baru' => $req->untukLog(), 'user' => $petugasRs]
            );

            return $req->fresh();
        });
    }
}
