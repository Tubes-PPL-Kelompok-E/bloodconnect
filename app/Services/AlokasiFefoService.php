<?php

namespace App\Services;

use App\Models\DetailAlokasiDarah;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use App\Models\Notifikasi;
use App\Models\PermintaanDarah;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AlokasiFefoService
{
    /** Alokasi berdasarkan tanggal kedaluwarsa terdekat (FEFO), atomik dan aman dari race condition. */
    public function setujui(PermintaanDarah $permintaan, User $aktor): PermintaanDarah
    {
        return DB::transaction(function () use ($permintaan, $aktor) {
            $p = PermintaanDarah::query()->lockForUpdate()->findOrFail($permintaan->id);
            if ($p->status !== 'menunggu') {
                throw ValidationException::withMessages(['status' => 'Hanya permintaan Menunggu yang dapat diproses.']);
            }

            $sisa = (int) $p->volume_diminta;
            $kantongs = KantongDarah::query()->where('status', 'ready')
                ->where('golongan', $p->golongan)->where('rhesus', $p->rhesus)->where('komponen', $p->komponen)
                ->whereDate('tanggal_kedaluwarsa', '>=', today())
                ->orderBy('tanggal_kedaluwarsa')->orderBy('id')->lockForUpdate()->get();

            foreach ($kantongs as $kantong) {
                if ($sisa <= 0) break;
                // Kantong fisik di-reserve seluruhnya; nilai detail mencatat volume yang dipenuhi.
                $volume = min((int) $kantong->volume_ml, $sisa);
                $kantong->update(['status' => 'reserved']);
                DetailAlokasiDarah::create([
                    'permintaan_id' => $p->id,
                    'kantong_id' => $kantong->id,
                    'volume_dialokasikan' => $volume,
                    'dialokasikan_oleh' => $aktor->id,
                ]);
                $sisa -= $volume;
            }

            $terpenuhi = (int) $p->volume_diminta - $sisa;
            $p->update(['status' => 'disetujui', 'volume_dialokasikan' => $terpenuhi, 'diproses_oleh' => $aktor->id, 'diproses_pada' => now(), 'alasan_penolakan' => null]);
            LogTransaksi::catat('permintaan_disetujui', 'permintaan_darah', $p->id,
                "Permintaan #{$p->id} disetujui; terpenuhi {$terpenuhi} dari {$p->volume_diminta} ml.",
                ['baru' => ['status' => 'disetujui', 'volume_dialokasikan' => $terpenuhi, 'volume_diminta' => $p->volume_diminta], 'user' => $aktor]);
            $this->notifikasiRs($p, 'Permintaan darah disetujui', "Permintaan #{$p->id} disetujui. Terpenuhi {$terpenuhi} dari {$p->volume_diminta} ml.");
            return $p->fresh(['instansi', 'detailAlokasi.kantong']);
        }, 3);
    }

    public function tolak(PermintaanDarah $permintaan, User $aktor, string $alasan): PermintaanDarah
    {
        return DB::transaction(function () use ($permintaan, $aktor, $alasan) {
            $p = PermintaanDarah::query()->lockForUpdate()->findOrFail($permintaan->id);
            if ($p->status !== 'menunggu') throw ValidationException::withMessages(['status' => 'Hanya permintaan Menunggu yang dapat ditolak.']);
            $p->update(['status' => 'ditolak', 'alasan_penolakan' => $alasan, 'diproses_oleh' => $aktor->id, 'diproses_pada' => now()]);
            LogTransaksi::catat('permintaan_ditolak', 'permintaan_darah', $p->id, "Permintaan #{$p->id} ditolak.", ['baru' => ['status' => 'ditolak', 'alasan_penolakan' => $alasan], 'user' => $aktor]);
            $this->notifikasiRs($p, 'Permintaan darah ditolak', "Permintaan #{$p->id} ditolak. Alasan: {$alasan}");
            return $p;
        }, 3);
    }

    public function gantiKantong(PermintaanDarah $permintaan, DetailAlokasiDarah $detail, int $kantongBaruId, User $aktor): void
    {
        DB::transaction(function () use ($permintaan, $detail, $kantongBaruId, $aktor) {
            $p = PermintaanDarah::query()->lockForUpdate()->findOrFail($permintaan->id);
            $d = DetailAlokasiDarah::query()->where('permintaan_id', $p->id)->lockForUpdate()->findOrFail($detail->id);
            if ($p->status !== 'disetujui') throw ValidationException::withMessages(['status' => 'Permintaan belum disetujui.']);
            $baru = KantongDarah::query()->lockForUpdate()->findOrFail($kantongBaruId);
            if ($baru->status !== 'ready' || $baru->tanggal_kedaluwarsa->lt(today()) || $baru->golongan !== $p->golongan || $baru->rhesus !== $p->rhesus || $baru->komponen !== $p->komponen || $baru->volume_ml < $d->volume_dialokasikan) {
                throw ValidationException::withMessages(['kantong_id' => 'Kantong pengganti harus Ready, belum kedaluwarsa, cocok golongan/rhesus/komponen, dan volumenya cukup.']);
            }
            $lama = $d->kantong;
            $lama->update(['status' => 'ready']);
            $baru->update(['status' => 'reserved']);
            $d->update(['kantong_id' => $baru->id, 'dialokasikan_oleh' => $aktor->id]);
            LogTransaksi::catat('alokasi_diubah', 'detail_alokasi_darah', $d->id, "Kantong {$lama->kode_batch} diganti {$baru->kode_batch}.", ['lama' => $lama->untukLog(), 'baru' => $baru->untukLog(), 'user' => $aktor]);
        }, 3);
    }

    /** Lepas satu detail, atau seluruh alokasi bila detail null. */
    public function lepaskan(PermintaanDarah $permintaan, ?DetailAlokasiDarah $detail, User $aktor): void
    {
        DB::transaction(function () use ($permintaan, $detail, $aktor) {
            $p = PermintaanDarah::query()->lockForUpdate()->findOrFail($permintaan->id);
            $q = DetailAlokasiDarah::query()->where('permintaan_id', $p->id);
            if ($detail) $q->whereKey($detail->id);
            $details = $q->lockForUpdate()->get();
            foreach ($details as $d) {
                $kantong = KantongDarah::query()->lockForUpdate()->find($d->kantong_id);
                if ($kantong && $kantong->status === 'reserved') $kantong->update(['status' => 'ready']);
                LogTransaksi::catat('alokasi_dilepas', 'detail_alokasi_darah', $d->id, "Alokasi kantong dilepas dari permintaan #{$p->id}.", ['lama' => ['kantong_id' => $d->kantong_id, 'volume' => $d->volume_dialokasikan], 'user' => $aktor]);
                $d->delete();
            }
            $total = (int) $p->detailAlokasi()->sum('volume_dialokasikan');
            $p->update(['volume_dialokasikan' => $total]);
            if (!$detail) $p->update(['status' => 'menunggu', 'diproses_oleh' => null, 'diproses_pada' => null]);
        }, 3);
    }

    private function notifikasiRs(PermintaanDarah $p, string $judul, string $pesan): void
    {
        $instansi = $p->instansi;
        $users = User::role('petugas_rs')->where('instansi', $instansi->nama)->get();
        foreach ($users as $user) {
            Notifikasi::create(['user_id' => $user->id, 'jenis' => 'respons', 'judul' => $judul, 'pesan' => $pesan, 'url' => route('petugas.permintaan.show', $p)]);
        }
    }
}
