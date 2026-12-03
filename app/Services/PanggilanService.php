<?php

namespace App\Services;

use App\Models\Instansi;
use App\Models\LogTransaksi;
use App\Models\PanggilanPendonor;
use App\Models\Pendonor;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PanggilanService
{
    public function __construct(private NotifikasiService $notifikasi)
    {
    }

    /**
     * Pendonor yang cocok golongan + rhesus, sudah memenuhi jeda donor, dan (opsional) sekota.
     * Pendonor yang masih punya panggilan golongan sama yang belum dijawab tidak ditawarkan lagi.
     */
    public function cariPendonorSesuai(string $golongan, string $rhesus, ?string $kota = null): Collection
    {
        return Pendonor::cocok($golongan, $rhesus)
            ->when($kota, fn ($q) => $q->whereLike('kota', $kota))
            ->whereDoesntHave('panggilan', fn ($q) => $q
                ->where('status', 'terkirim')->where('golongan', $golongan)->where('rhesus', $rhesus))
            ->orderBy('nama')
            ->get()
            ->filter(fn (Pendonor $p) => $p->layakPada())
            ->values();
    }

    /**
     * Kirim panggilan (hanya ke pendonor yang benar-benar sesuai dan layak).
     *
     * @param  iterable<int>  $pendonorIds
     * @return int jumlah panggilan yang terkirim
     */
    public function kirim(iterable $pendonorIds, string $golongan, string $rhesus, string $pesan, User $pengirim): int
    {
        $sesuai = $this->cariPendonorSesuai($golongan, $rhesus)->keyBy('id');
        $terkirim = 0;

        DB::transaction(function () use ($pendonorIds, $golongan, $rhesus, $pesan, $pengirim, $sesuai, &$terkirim) {
            foreach ($pendonorIds as $id) {
                $pendonor = $sesuai->get((int) $id);
                if (! $pendonor) {
                    continue; // tidak cocok / belum layak / sudah dipanggil
                }

                // Kunci pendonor lalu cek ulang, agar dua petugas yang mengirim bersamaan tidak membuat panggilan ganda.
                Pendonor::whereKey($pendonor->id)->lockForUpdate()->first();
                $sudahDipanggil = PanggilanPendonor::where('pendonor_id', $pendonor->id)
                    ->where('status', 'terkirim')->where('golongan', $golongan)->where('rhesus', $rhesus)->exists();
                if ($sudahDipanggil) {
                    continue;
                }

                $panggilan = PanggilanPendonor::create([
                    'pendonor_id'  => $pendonor->id,
                    'golongan'     => $golongan,
                    'rhesus'       => $rhesus,
                    'pesan'        => $pesan,
                    'status'       => 'terkirim',
                    'dikirim_pada' => now(),
                    'dibuat_oleh'  => $pengirim->id,
                ]);

                if ($pendonor->user) {
                    $simbol = $rhesus === 'pos' ? '+' : '-';
                    $this->notifikasi->kirim(
                        $pendonor->user, 'panggilan',
                        "Panggilan donor darurat: golongan {$golongan} ({$simbol})",
                        $pesan, route('pendonor.panggilan.show', $panggilan)
                    );
                }

                LogTransaksi::catat(
                    'panggilan_dikirim', 'panggilan', $panggilan->id,
                    "Panggilan golongan {$golongan} ({$rhesus}) dikirim ke {$pendonor->nama} ({$pendonor->kode_donor}).",
                    ['baru' => ['pendonor_id' => $pendonor->id, 'golongan' => $golongan, 'rhesus' => $rhesus], 'user' => $pengirim]
                );
                $terkirim++;
            }
        });

        return $terkirim;
    }

    /**
     * Pendonor menjawab panggilan miliknya (bersedia / tidak bersedia).
     * Panggilan hanya bisa dijawab sekali. Baris dikunci agar dua klik bersamaan tidak menimpa jawaban.
     *
     * @throws PendaftaranDitolak bila panggilan bukan milik pendonor atau sudah dijawab
     */
    public function respons(PanggilanPendonor $panggilan, Pendonor $pendonor, string $jawaban): PanggilanPendonor
    {
        return DB::transaction(function () use ($panggilan, $pendonor, $jawaban) {
            $p = PanggilanPendonor::whereKey($panggilan->id)->lockForUpdate()->firstOrFail();

            if ($p->pendonor_id !== $pendonor->id) {
                throw new PendaftaranDitolak('Panggilan ini bukan milik Anda.');
            }

            if ($p->status === 'ditarik') {
                throw new PendaftaranDitolak('Panggilan ini sudah ditarik oleh UTD PMI, jadi tidak perlu dijawab.');
            }

            if ($p->sudahDijawab()) {
                throw new PendaftaranDitolak('Panggilan ini sudah Anda jawab sebelumnya dan tidak dapat diubah.');
            }

            $p->update(['status' => $jawaban, 'direspons_pada' => now()]);

            $label = $jawaban === 'bersedia' ? 'BERSEDIA' : 'TIDAK BERSEDIA';
            $penerima = $p->pengirim ? collect([$p->pengirim]) : $this->notifikasi->petugasBankDarah();
            $this->notifikasi->kirim(
                $penerima, 'respons',
                "Respons panggilan: {$pendonor->nama} {$label}",
                "{$pendonor->nama} ({$pendonor->kode_donor}, {$p->golonganLengkap()}) menjawab {$label} untuk panggilan donor darah.",
                route('admin.panggilan')
            );

            LogTransaksi::catat(
                'panggilan_direspons', 'panggilan', $p->id,
                "{$pendonor->nama} menjawab panggilan #{$p->id}: {$label}.",
                ['lama' => ['status' => 'terkirim'], 'baru' => ['status' => $jawaban], 'user' => $pendonor->user]
            );

            return $p;
        });
    }

    /**
     * Admin menarik panggilan yang belum dijawab. Baris dikunci agar tidak bentrok dengan jawaban pendonor.
     *
     * @throws PendaftaranDitolak bila panggilan sudah dijawab atau sudah ditarik
     */
    public function tarik(PanggilanPendonor $panggilan, User $oleh): PanggilanPendonor
    {
        return DB::transaction(function () use ($panggilan, $oleh) {
            $p = PanggilanPendonor::whereKey($panggilan->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'terkirim') {
                throw new PendaftaranDitolak('Hanya panggilan yang belum dijawab yang dapat ditarik.');
            }

            $p->update(['status' => 'ditarik']);

            if ($p->pendonor->user) {
                $this->notifikasi->kirim(
                    $p->pendonor->user, 'panggilan',
                    "Panggilan donor golongan {$p->golonganLengkap()} ditarik",
                    'UTD PMI menarik panggilan ini. Anda tidak perlu menjawabnya.',
                    route('pendonor.panggilan.show', $p)
                );
            }

            LogTransaksi::catat(
                'panggilan_ditarik', 'panggilan', $p->id,
                "Panggilan #{$p->id} untuk {$p->pendonor->nama} ditarik sebelum dijawab.",
                ['lama' => ['status' => 'terkirim'], 'baru' => ['status' => 'ditarik'], 'user' => $oleh]
            );

            return $p;
        });
    }

    
    /**
     * Admin mengubah pesan panggilan yang belum dijawab. Baris dikunci agar tidak bentrok dengan jawaban pendonor.
     *
     * @throws PendaftaranDitolak bila panggilan sudah dijawab atau sudah ditarik
     */
    public function ubahPesan(PanggilanPendonor $panggilan, string $pesanBaru, User $oleh): PanggilanPendonor
    {
        return DB::transaction(function () use ($panggilan, $pesanBaru, $oleh) {
            $p = PanggilanPendonor::whereKey($panggilan->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'terkirim') {
                throw new PendaftaranDitolak('Hanya pesan panggilan yang belum dijawab yang dapat diubah.');
            }

            $pesanLama = $p->pesan;

            if ($pesanLama === $pesanBaru) {
                return $p;
            }

            $p->update(['pesan' => $pesanBaru]);

            if ($p->pendonor->user) {
                $this->notifikasi->kirim(
                    $p->pendonor->user, 'panggilan',
                    "Pesan panggilan donor golongan {$p->golonganLengkap()} diperbarui",
                    $pesanBaru,
                    route('pendonor.panggilan.show', $p)
                );
            }

            LogTransaksi::catat(
                'panggilan_diubah', 'panggilan', $p->id,
                "Pesan panggilan #{$p->id} untuk {$p->pendonor->nama} diubah.",
                ['lama' => ['pesan' => $pesanLama], 'baru' => ['pesan' => $pesanBaru], 'user' => $oleh]
            );

            return $p;
        });
    }
}
