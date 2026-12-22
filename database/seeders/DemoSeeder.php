<?php

namespace Database\Seeders;

use App\Models\Donasi;
use App\Models\Instansi;
use App\Models\KantongDarah;
use App\Models\KegiatanDonor;
use App\Models\LogTransaksi;
use App\Models\PanggilanPendonor;
use App\Models\PendaftaranKegiatan;
use App\Models\PermintaanDarah;
use App\Models\Pendonor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Data contoh untuk demo/uji manual. Aman dijalankan ulang: berhenti bila sudah ada data kantong.
 * Tanggal dibuat relatif terhadap hari ini supaya dashboard selalu terisi (ada yang segera kedaluwarsa, dsb).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (KantongDarah::exists()) {
            return;
        }

        mt_srand(2026); // hasil acak selalu sama agar demo konsisten

        $admin = User::where('email', 'admin.pmi@bloodconnect.id')->first();
        $this->seedPendonor();
        $this->seedKantong($admin);
        $this->seedKegiatan($admin);
        $this->seedPermintaan($admin);
        $this->seedPanggilan($admin);
    }

    private function seedPendonor(): void
    {
        // [nama, L/P, golongan, rhesus, kota, hari sejak donasi terakhir (null = belum pernah)]
        $data = [
            ['Pendonor Contoh',     'L', 'O',  'pos', 'Jakarta Pusat',    120],
            ['Siti Rahmawati',      'P', 'O',  'pos', 'Jakarta Pusat',    10],   // belum layak (jeda 60 hari)
            ['Budi Santoso',        'L', 'O',  'pos', 'Jakarta Pusat',    75],
            ['Dewi Anggraini',      'P', 'A',  'pos', 'Jakarta Pusat',    90],
            ['Rizky Pratama',       'L', 'B',  'pos', 'Jakarta Selatan',  200],
            ['Muhammad Subhan',     'L', 'AB', 'pos', 'Jakarta Pusat',    null],
            ['Nadia Putri',         'P', 'AB', 'pos', 'Jakarta Pusat',    130],
            ['Agus Hermawan',       'L', 'O',  'neg', 'Jakarta Pusat',    100],
            ['Lestari Wulandari',   'P', 'B',  'neg', 'Jakarta Timur',    80],
            ['Fajar Nugraha',       'L', 'A',  'neg', 'Bandung',          150],
            ['Maya Sari',           'P', 'O',  'pos', 'Bekasi',           95],
            ['Hendra Gunawan',      'L', 'AB', 'neg', 'Jakarta Pusat',    62],
        ];

        foreach ($data as $i => [$nama, $jk, $gol, $rh, $kota, $hari]) {
            $p = Pendonor::create([
                'kode_donor'    => Pendonor::generateKode(),
                'nama'          => $nama,
                'tanggal_lahir' => today()->subYears(22 + $i)->subDays($i * 11),
                'jenis_kelamin' => $jk,
                'golongan'      => $gol,
                'rhesus'        => $rh,
                'no_hp'         => '0812' . str_pad((string) (3000000 + $i * 7919), 8, '0', STR_PAD_LEFT),
                'kota'          => $kota,
                'alamat'        => 'Jl. Contoh No. ' . (10 + $i),
            ]);

            if ($hari !== null) {
                Donasi::create(['pendonor_id' => $p->id, 'tanggal_donor' => today()->subDays($hari),
                    'volume_ml' => 350, 'lokasi' => 'UTD PMI Kota']);
                Donasi::create(['pendonor_id' => $p->id, 'tanggal_donor' => today()->subDays($hari + 130),
                    'volume_ml' => 350, 'lokasi' => 'Mobile Unit']);
            }
        }

        // Hubungkan akun contoh dengan data pendonor agar portal pendonor bisa dicoba.
        $this->hubungkan('pendonor@bloodconnect.id', 'Pendonor Contoh', 'Pendonor Contoh');
        $this->hubungkan('pendonor2@bloodconnect.id', 'Siti Rahmawati', 'Siti Rahmawati');
    }

    private function hubungkan(string $email, string $namaAkun, string $namaPendonor): void
    {
        $user = User::withTrashed()->firstOrCreate(
            ['email' => $email],
            ['name' => $namaAkun, 'instansi' => 'Umum', 'password' => 'password123']
        );
        $user->syncRoles(['pendonor']);
        Pendonor::where('nama', $namaPendonor)->update(['user_id' => $user->id]);
    }

    private function seedKantong(?User $admin): void
    {
        // jumlah kantong Ready per golongan + rhesus (sengaja ada yang di bawah batas minimum 50)
        $jumlah = [
            ['A', 'pos', 58], ['B', 'pos', 54], ['AB', 'pos', 36], ['O', 'pos', 66],
            ['A', 'neg', 21], ['B', 'neg', 18], ['AB', 'neg', 6],  ['O', 'neg', 24],
        ];
        $komponenBobot = ['prc' => 70, 'wb' => 15, 'tc' => 5, 'ffp' => 10];
        $seq = 0;
        $baris = [];
        $log = [];

        $buat = function (string $g, string $r, string $komp, int $hariLalu, string $status, ?string $hasil = null) use (&$seq, &$baris, $admin) {
            $donor = today()->subDays($hariLalu);
            $exp = $donor->copy()->addDays(KantongDarah::MASA_SIMPAN[$komp]);
            $seq++;
            $baris[] = [
                'kode_batch'          => sprintf('BATCH-%s-%s%s%03d', $donor->format('Ymd'), $g, $r === 'pos' ? 'P' : 'N', $seq),
                'tanggal_donor'       => $donor->toDateString(),
                'volume_ml'           => $komp === 'tc' ? 250 : 350,
                'komponen'            => $komp,
                'golongan'            => $g,
                'rhesus'              => $r,
                'tanggal_kedaluwarsa' => $exp->toDateString(),
                'status'              => $status,
                'lokasi_simpan'       => match ($status) { 'ready' => 'Cold Room 1', 'karantina' => 'Karantina', default => KantongDarah::STATUS[$status] },
                'hasil_uji'           => $hasil,
                'tanggal_uji'         => $hasil ? $donor->copy()->addDay()->toDateString() : null,
                'dibuat_oleh'         => $admin?->id,
                'created_at'          => $donor->copy()->setTime(9, 0),
                'updated_at'          => $donor->copy()->setTime(9, 0),
            ];
        };

        foreach ($jumlah as [$g, $r, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $komp = $this->pilihBobot($komponenBobot);
                $maks = KantongDarah::MASA_SIMPAN[$komp];
                // umur kantong: 0..(masa simpan - 2) hari -> sisa masa simpan minimal 2 hari
                $umur = $komp === 'ffp' ? mt_rand(0, 200) : mt_rand(0, max(1, $maks - 2));
                $buat($g, $r, $komp, $umur, 'ready', 'non_reaktif');
            }
        }
        // karantina (antrean uji saring), ditahan (reaktif), kedaluwarsa & dimusnahkan
        foreach ([['A', 'pos'], ['O', 'pos'], ['B', 'pos'], ['AB', 'pos'], ['O', 'neg'], ['A', 'neg']] as [$g, $r]) {
            $buat($g, $r, 'prc', mt_rand(0, 2), 'karantina');
        }
        $buat('B', 'pos', 'prc', 5, 'ditahan', 'reaktif');
        $buat('O', 'pos', 'wb', 6, 'ditahan', 'reaktif');
        foreach ([['A', 'pos'], ['O', 'pos'], ['B', 'pos']] as [$g, $r]) {
            $buat($g, $r, 'prc', 38, 'kedaluwarsa', 'non_reaktif');
        }
        foreach ([['AB', 'pos'], ['O', 'neg']] as [$g, $r]) {
            $buat($g, $r, 'prc', 42, 'dimusnahkan', 'non_reaktif');
        }

        foreach (array_chunk($baris, 200) as $chunk) {
            KantongDarah::insert($chunk);
        }

        // Jejak audit: setiap kantong tercatat masuk pada tanggal donornya; yang kedaluwarsa/dimusnahkan juga dicatat.
        foreach (KantongDarah::orderBy('id')->get() as $k) {
            LogTransaksi::catat('kantong_masuk', 'kantong', $k->id,
                "Kantong {$k->kode_batch} dicatat masuk berstatus Karantina.",
                ['baru' => $k->untukLog() + ['status' => 'karantina'], 'user' => $admin, 'waktu' => $k->created_at]);

            if (in_array($k->status, ['kedaluwarsa', 'dimusnahkan'], true)) {
                LogTransaksi::catat('kantong_kedaluwarsa', 'kantong', $k->id,
                    "Kantong {$k->kode_batch} melewati tanggal kedaluwarsa.",
                    ['baru' => $k->untukLog() + ['status' => 'kedaluwarsa'], 'user' => null, 'waktu' => $k->tanggal_kedaluwarsa->copy()->addDay()->setTime(0, 5)]);
            }
            if ($k->status === 'dimusnahkan') {
                LogTransaksi::catat('kantong_dimusnahkan', 'kantong', $k->id,
                    "Pemusnahan kantong {$k->kode_batch} dicatat.",
                    ['baru' => $k->untukLog() + ['status' => 'dimusnahkan'], 'user' => $admin, 'waktu' => $k->tanggal_kedaluwarsa->copy()->addDays(2)->setTime(10, 0)]);
            }
        }
    }

    private function pilihBobot(array $bobot): string
    {
        $r = mt_rand(1, array_sum($bobot));
        foreach ($bobot as $k => $b) {
            if (($r -= $b) <= 0) {
                return $k;
            }
        }

        return array_key_first($bobot);
    }

    private function seedKegiatan(?User $admin): void
    {
        $data = [
            ['Donor Darah Peduli Kampus - Telkom University', 7, '08:00', '14:00', 150, 'Gedung TULT Lt.1', 'Jl. Telekomunikasi No. 1, Terusan Buahbatu'],
            ['Mobile Unit - Plaza Indonesia', 14, '10:00', '16:00', 100, 'Atrium Utama Mall', 'Jl. M.H. Thamrin No. 28-30, Jakarta Pusat'],
            ['Aksi Donor Rutin UTD PMI Kota', 21, '08:30', '17:00', 2, 'Gedung Donor PMI Lt. 2', 'Jl. Kramat Raya No. 47, Jakarta Pusat'],
        ];
        $kegiatan = [];
        foreach ($data as [$judul, $hari, $mulai, $selesai, $kuota, $tempat, $alamat]) {
            $kegiatan[] = KegiatanDonor::create([
                'judul' => $judul, 'tanggal' => today()->addDays($hari), 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
                'kuota' => $kuota, 'nama_tempat' => $tempat, 'alamat' => $alamat, 'status' => 'terbuka', 'dibuat_oleh' => $admin?->id,
            ]);
        }
        KegiatanDonor::create([
            'judul' => 'Donor Darah Hari Pahlawan (ditutup)', 'tanggal' => today()->addDays(3), 'jam_mulai' => '09:00', 'jam_selesai' => '13:00',
            'kuota' => 80, 'nama_tempat' => 'Balai Kota', 'alamat' => 'Jl. Medan Merdeka Selatan No. 8', 'status' => 'ditutup', 'dibuat_oleh' => $admin?->id,
        ]);

        // Kegiatan ketiga sudah penuh (kuota 2) untuk mencoba penolakan "kuota penuh".
        foreach (['Budi Santoso', 'Dewi Anggraini'] as $nama) {
            PendaftaranKegiatan::create([
                'pendonor_id' => Pendonor::where('nama', $nama)->value('id'), 'kegiatan_id' => $kegiatan[2]->id,
                'tanggal_daftar' => now()->subDays(2), 'status_kehadiran' => 'terdaftar',
            ]);
        }
        PendaftaranKegiatan::create([
            'pendonor_id' => Pendonor::where('nama', 'Nadia Putri')->value('id'), 'kegiatan_id' => $kegiatan[0]->id,
            'tanggal_daftar' => now()->subDay(), 'status_kehadiran' => 'terdaftar',
        ]);
    }

    private function seedPermintaan(?User $admin): void
    {
        $rs = Instansi::where('tipe', 'rumah_sakit')->orderBy('id')->get();
        $petugasRs = User::where('email', 'petugas.rs@bloodconnect.id')->first(); // instansi "RSUD Jakarta"
        $rsd = $rs->firstWhere('nama', 'RSUD Jakarta') ?? $rs->first();

        $buat = function (array $a) use ($admin, $petugasRs, $rsd) {
            return PermintaanDarah::create($a + [
                'kode' => PermintaanDarah::generateKode(), 'instansi_id' => $rsd->id, 'dibuat_oleh' => $petugasRs?->id,
                'komponen' => 'prc', 'stok_kurang' => false,
            ]);
        };

        $menunggu = $buat(['nama_pasien' => 'Siti Aminah', 'ruang' => 'Ruang Melati', 'no_rm' => 'RM-002145', 'golongan' => 'O', 'rhesus' => 'pos',
            'jumlah' => 1, 'komponen' => 'wb', 'prioritas' => 'rutin', 'status' => 'menunggu', 'diajukan_pada' => now()->subHours(3)]);

        $transit = $buat(['nama_pasien' => 'Budi Santoso', 'ruang' => 'ICU Bed 04', 'no_rm' => 'RM-001873', 'golongan' => 'A', 'rhesus' => 'pos',
            'jumlah' => 2, 'prioritas' => 'cito', 'status' => 'dalam_perjalanan', 'diajukan_pada' => now()->subHour(),
            'kurir_nama' => 'Ahmad', 'kurir_kendaraan' => 'B 1234 XYZ', 'suhu_cold_box' => 4.5, 'posisi_terakhir' => 'Jl. Sudirman',
            'divalidasi_oleh' => $admin?->id, 'divalidasi_pada' => now()->subMinutes(40)]);
        $this->alokasi($transit, 'reserved', $admin, now()->subMinutes(40));

        $selesai = $buat(['nama_pasien' => 'Rina Marlina', 'ruang' => 'Ruang Mawar', 'no_rm' => 'RM-000912', 'golongan' => 'B', 'rhesus' => 'pos',
            'jumlah' => 2, 'prioritas' => 'rutin', 'status' => 'diterima', 'diajukan_pada' => now()->subDays(3),
            'kurir_nama' => 'Dedi', 'kurir_kendaraan' => 'B 5678 ABC', 'suhu_cold_box' => 5.0,
            'divalidasi_oleh' => $admin?->id, 'divalidasi_pada' => now()->subDays(3)->addHour(), 'selesai_pada' => now()->subDays(3)->addHours(3)]);
        $this->alokasi($selesai, 'terpakai', $admin, now()->subDays(3)->addHour());
    }

    /** Ambil kantong Ready kedaluwarsa terdekat (FEFO) untuk permintaan, ubah status, dan catat sebagai keluar. */
    private function alokasi(PermintaanDarah $p, string $statusBaru, ?User $admin, Carbon $waktu): void
    {
        $kantong = KantongDarah::where('status', 'ready')->where('golongan', $p->golongan)->where('rhesus', $p->rhesus)
            ->where('komponen', $p->komponen)->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->orderBy('tanggal_kedaluwarsa')->orderBy('id')->limit($p->jumlah)->get();

        foreach ($kantong as $k) {
            $k->update(['status' => $statusBaru, 'lokasi_simpan' => "Dialokasikan {$p->kode}"]);
            LogTransaksi::catat('kantong_keluar', 'kantong', $k->id, "Kantong {$k->kode_batch} dikirim untuk {$p->kode}.",
                ['lama' => ['status' => 'ready'], 'baru' => $k->untukLog() + ['status' => $statusBaru, 'permintaan' => $p->kode], 'user' => $admin, 'waktu' => $waktu]);
        }
        $p->kantong()->attach($kantong->pluck('id')->all());
    }

    private function seedPanggilan(?User $admin): void
    {
        $contoh = Pendonor::where('nama', 'Pendonor Contoh')->first();     // O+ dan layak
        $budi = Pendonor::where('nama', 'Budi Santoso')->first();          // O+ dan layak
        $pesan = 'Stok golongan O (+) menipis. Mohon bersedia mendonor di UTD PMI Kota dalam 2 hari ke depan.';

        PanggilanPendonor::create(['pendonor_id' => $contoh->id, 'golongan' => 'O', 'rhesus' => 'pos', 'pesan' => $pesan,
            'status' => 'terkirim', 'dikirim_pada' => now()->subHours(2), 'dibuat_oleh' => $admin?->id]);
        PanggilanPendonor::create(['pendonor_id' => $budi->id, 'golongan' => 'O', 'rhesus' => 'pos', 'pesan' => $pesan,
            'status' => 'bersedia', 'dikirim_pada' => now()->subHours(5), 'direspons_pada' => now()->subHours(4), 'dibuat_oleh' => $admin?->id]);
    }
}
