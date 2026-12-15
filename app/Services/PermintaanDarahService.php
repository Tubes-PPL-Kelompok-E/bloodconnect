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
     * Setujui permintaan dan alokasikan kantong darah sesuai aturan FEFO (otomatis atau pilihan manual).
     * Mendukung alokasi penuh maupun alokasi sebagian bila stok Ready tersedia lebih sedikit dari jumlah diminta.
     * Mengunci baris permintaan dan kantong dalam satu transaksi DB agar tidak terjadi alokasi ganda.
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
                if (count($ids) < 1 || count($ids) > $butuh) {
                    throw ValidationException::withMessages([
                        'kantong_ids' => "Jumlah kantong yang dipilih (" . count($ids) . ") harus antara 1 sampai {$butuh} kantong.",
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

                if ($kandidat->count() !== count($ids)) {
                    throw ValidationException::withMessages([
                        'kantong_ids' => 'Sebagian kantong yang dipilih tidak lagi berstatus Ready, sudah teralokasi, atau tidak sesuai golongan/komponen.',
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

                if ($kandidat->isEmpty()) {
                    throw ValidationException::withMessages([
                        'stok' => "Stok Ready tidak tersedia (0 dari {$butuh} kantong). Silakan tolak permintaan ini.",
                    ]);
                }
            }

            $waktu = now();
            foreach ($kandidat as $kantong) {
                if (AlokasiPermintaan::where('kantong_id', $kantong->id)->exists()) {
                    throw ValidationException::withMessages([
                        'stok' => "Kantong {$kantong->kode_batch} sudah teralokasi ke permintaan lain.",
                    ]);
                }

                $lokasiAsal = $kantong->lokasi_simpan;

                AlokasiPermintaan::create([
                    'permintaan_id'     => $req->id,
                    'kantong_id'        => $kantong->id,
                    'lokasi_asal'       => $lokasiAsal,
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
            $jumlahDialokasikan = $kandidat->count();
            $sebagian = $jumlahDialokasikan < $butuh;

            $req->update([
                'status'              => 'disetujui',
                'jumlah_dialokasikan' => $jumlahDialokasikan,
                'catatan_pmi'         => $catatanPmi,
                'diproses_oleh'       => $adminPmi->id,
                'diproses_pada'       => $waktu,
            ]);

            $kodeDialokasikan = $kandidat->pluck('kode_batch')->implode(', ');
            $infoSebagian = $sebagian ? " [alokasi sebagian {$jumlahDialokasikan}/{$butuh}]" : '';
            LogTransaksi::catat(
                'permintaan_disetujui',
                'permintaan',
                $req->id,
                "Permintaan {$req->nomor_permintaan} disetujui{$infoSebagian} ({$jumlahDialokasikan} kantong FEFO: {$kodeDialokasikan}).",
                ['lama' => $lama, 'baru' => $req->untukLog() + ['kantong' => $kandidat->pluck('kode_batch')->all()], 'user' => $adminPmi]
            );

            return $req->fresh(['alokasi.kantong', 'pemohon']);
        });

        if ($hasil->pemohon) {
            $judul = $hasil->isAlokasiSebagian()
                ? "Permintaan Disetujui Sebagian ({$hasil->jumlah_dialokasikan}/{$hasil->jumlah_diminta}): {$hasil->nomor_permintaan}"
                : "Permintaan Disetujui: {$hasil->nomor_permintaan}";
            $pesan = $hasil->isAlokasiSebagian()
                ? "{$hasil->jumlah_dialokasikan} dari {$hasil->jumlah_diminta} kantong {$hasil->golonganLengkap()} " . strtoupper($hasil->komponen) . " berhasil dialokasikan oleh UTD PMI (alokasi sebagian)."
                : "{$hasil->jumlah_dialokasikan} kantong {$hasil->golonganLengkap()} " . strtoupper($hasil->komponen) . " telah dialokasikan oleh UTD PMI.";

            $this->notifikasi->kirim(
                $hasil->pemohon,
                'permintaan_disetujui',
                $judul,
                $pesan,
                route('petugas.permintaan.show', $hasil)
            );
        }

        return $hasil;
    }

    /**
     * Ubah alokasi: ganti satu kantong teralokasi dengan kantong Ready lain yang sesuai kriteria.
     * Kantong lama dikembalikan ke status Ready, kantong pengganti menjadi Reserved.
     */
    public function gantiKantong(
        PermintaanDarah $permintaan,
        AlokasiPermintaan $alokasi,
        int $kantongBaruId,
        User $adminPmi,
        ?string $catatan = null
    ): PermintaanDarah {
        [$hasil, $kodeLama, $kodeBaru] = DB::transaction(function () use ($permintaan, $alokasi, $kantongBaruId, $adminPmi, $catatan) {
            $req = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($req->status !== 'disetujui') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Perubahan alokasi hanya dapat dilakukan pada permintaan yang berstatus Disetujui.',
                ]);
            }

            $itemAlokasi = AlokasiPermintaan::whereKey($alokasi->id)->lockForUpdate()->firstOrFail();
            if ($itemAlokasi->permintaan_id !== $req->id) {
                throw ValidationException::withMessages([
                    'alokasi' => 'Data alokasi tidak sesuai dengan permintaan ini.',
                ]);
            }

            if ((int) $itemAlokasi->kantong_id === $kantongBaruId) {
                throw ValidationException::withMessages([
                    'kantong_baru_id' => 'Kantong pengganti harus berbeda dengan kantong yang sedang dialokasikan.',
                ]);
            }

            $kantongLama = KantongDarah::whereKey($itemAlokasi->kantong_id)->lockForUpdate()->firstOrFail();
            $kantongBaru = KantongDarah::siapPakai()
                ->whereKey($kantongBaruId)
                ->where('golongan', $req->golongan)
                ->where('rhesus', $req->rhesus)
                ->where('komponen', $req->komponen)
                ->lockForUpdate()
                ->first();

            if (! $kantongBaru || AlokasiPermintaan::where('kantong_id', $kantongBaru->id)->exists()) {
                throw ValidationException::withMessages([
                    'kantong_baru_id' => 'Kantong pengganti tidak tersedia, sudah teralokasi, atau tidak sesuai golongan/komponen.',
                ]);
            }

            $lokasiAsalBaru = $kantongBaru->lokasi_simpan;

            // Kembalikan kantong lama ke Ready
            $kantongLama->update([
                'status'        => 'ready',
                'lokasi_simpan' => $itemAlokasi->lokasi_asal ?: 'Cold Room 1',
            ]);

            // Kunci kantong baru sebagai Reserved
            $kantongBaru->update([
                'status'        => 'reserved',
                'lokasi_simpan' => 'Reserved - ' . $req->nomor_permintaan,
            ]);

            $itemAlokasi->update([
                'kantong_id'        => $kantongBaru->id,
                'lokasi_asal'       => $lokasiAsalBaru,
                'dialokasikan_oleh' => $adminPmi->id,
                'dialokasikan_pada' => now(),
                'catatan'           => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : $itemAlokasi->catatan,
            ]);

            LogTransaksi::catat(
                'permintaan_alokasi_diubah',
                'permintaan',
                $req->id,
                "Alokasi {$req->nomor_permintaan} diubah: kantong {$kantongLama->kode_batch} diganti menjadi {$kantongBaru->kode_batch}.",
                [
                    'lama' => ['kantong' => $kantongLama->kode_batch],
                    'baru' => ['kantong' => $kantongBaru->kode_batch, 'catatan' => $catatan],
                    'user' => $adminPmi,
                ]
            );

            return [$req->fresh(['alokasi.kantong', 'pemohon']), $kantongLama->kode_batch, $kantongBaru->kode_batch];
        });

        if ($hasil->pemohon) {
            $this->notifikasi->kirim(
                $hasil->pemohon,
                'permintaan_alokasi_diubah',
                "Perubahan Alokasi Kantong: {$hasil->nomor_permintaan}",
                "Kantong {$kodeLama} pada permintaan {$hasil->nomor_permintaan} telah diganti menjadi {$kodeBaru} oleh UTD PMI.",
                route('petugas.permintaan.show', $hasil)
            );
        }

        return $hasil;
    }

    /**
     * Lepas seluruh alokasi kantong pada permintaan yang sudah disetujui:
     * semua kantong kembali ke status Ready, detail alokasi dihapus, dan permintaan kembali Menunggu Verifikasi.
     */
    public function lepasAlokasi(
        PermintaanDarah $permintaan,
        User $adminPmi,
        ?string $alasan = null
    ): PermintaanDarah {
        [$hasil, $kodeDilepas] = DB::transaction(function () use ($permintaan, $adminPmi, $alasan) {
            $req = PermintaanDarah::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($req->status !== 'disetujui') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Pelepasan alokasi hanya dapat dilakukan pada permintaan yang berstatus Disetujui.',
                ]);
            }

            $daftarAlokasi = AlokasiPermintaan::where('permintaan_id', $req->id)->lockForUpdate()->get();
            $kodeList = [];

            foreach ($daftarAlokasi as $item) {
                $kantong = KantongDarah::whereKey($item->kantong_id)->lockForUpdate()->first();
                if ($kantong) {
                    $kodeList[] = $kantong->kode_batch;
                    $kantong->update([
                        'status'        => 'ready',
                        'lokasi_simpan' => $item->lokasi_asal ?: 'Cold Room 1',
                    ]);
                }
                $item->delete();
            }

            $lama = $req->untukLog();
            $catatanBaru = $alasan !== null && trim($alasan) !== ''
                ? 'Alokasi dilepas: ' . trim($alasan)
                : $req->catatan_pmi;

            $req->update([
                'status'              => 'menunggu',
                'jumlah_dialokasikan' => 0,
                'catatan_pmi'         => $catatanBaru,
                'diproses_oleh'       => null,
                'diproses_pada'       => null,
            ]);

            $ringkasKode = implode(', ', $kodeList);
            LogTransaksi::catat(
                'permintaan_alokasi_dilepas',
                'permintaan',
                $req->id,
                "Alokasi {$req->nomor_permintaan} dilepas ({$ringkasKode}); kantong dikembalikan ke status Ready.",
                ['lama' => $lama + ['kantong' => $kodeList], 'baru' => $req->untukLog(), 'user' => $adminPmi]
            );

            return [$req->fresh(['pemohon']), $ringkasKode];
        });

        if ($hasil->pemohon) {
            $this->notifikasi->kirim(
                $hasil->pemohon,
                'permintaan_alokasi_dilepas',
                "Alokasi Permintaan Dilepas: {$hasil->nomor_permintaan}",
                "Alokasi kantong ({$kodeDilepas}) pada permintaan {$hasil->nomor_permintaan} telah dilepas oleh UTD PMI dan status kembali menunggu verifikasi.",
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
