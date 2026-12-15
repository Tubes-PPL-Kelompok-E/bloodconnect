<?php

namespace Tests\Feature;

use App\Models\AlokasiPermintaan;
use App\Models\Instansi;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use App\Models\Notifikasi;
use App\Models\PermintaanDarah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-15: Pengajuan permintaan darah oleh Petugas RS serta verifikasi
 * dan alokasi kantong darah berbasis FEFO oleh Petugas Bank Darah (Admin PMI).
 */
class Pbi15PermintaanDarahTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
    }

    private function buatRsDanPetugas(string $namaRs = 'RSUD Harapan Kita'): array
    {
        $rs = Instansi::create([
            'kode'    => Instansi::generateKode('rumah_sakit'),
            'nama'    => $namaRs,
            'tipe'    => 'rumah_sakit',
            'alamat'  => 'Jl. Kesehatan No. 1',
            'kota'    => 'Jakarta',
            'telepon' => '0215551234',
            'email'   => 'rs@example.id',
        ]);
        $petugas = $this->akun('petugas_rs', ['instansi' => $namaRs]);

        return [$rs, $petugas];
    }

    // ---------------------------------------------------------------- pengajuan oleh Petugas RS

    public function test_petugas_rs_dapat_mengajukan_permintaan_darah_dan_memicu_notifikasi_pmi(): void
    {
        $admin = $this->akun('admin_pmi');
        [$rs, $petugas] = $this->buatRsDanPetugas('RS Mitra Keluarga');

        $this->actingAs($petugas)
            ->post(route('petugas.permintaan.store'), [
                'golongan'       => 'O',
                'rhesus'         => 'pos',
                'komponen'       => 'prc',
                'jumlah_diminta' => 3,
                'urgensi'        => 'darurat',
                'nama_pasien'    => 'Tn. Budi',
                'diagnosa'       => 'Anemia Akut',
                'catatan_rs'     => 'Segera untuk IGD',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $permintaan = PermintaanDarah::firstOrFail();
        $this->assertSame($rs->id, $permintaan->instansi_id);
        $this->assertSame('RS Mitra Keluarga', $permintaan->nama_rs);
        $this->assertSame($petugas->id, $permintaan->pemohon_id);
        $this->assertSame('menunggu', $permintaan->status);
        $this->assertSame(3, $permintaan->jumlah_diminta);
        $this->assertSame(0, $permintaan->jumlah_dialokasikan);

        $this->assertDatabaseHas('log_transaksi', [
            'aksi'         => 'permintaan_dibuat',
            'entitas_tipe' => 'permintaan',
            'entitas_id'   => $permintaan->id,
        ]);

        $this->assertSame(1, Notifikasi::where('user_id', $admin->id)->where('jenis', 'permintaan_darah')->count());
    }

    public function test_validasi_form_pengajuan_permintaan_darah(): void
    {
        [, $petugas] = $this->buatRsDanPetugas();

        $this->actingAs($petugas)
            ->post(route('petugas.permintaan.store'), [
                'golongan'       => 'X',
                'rhesus'         => 'netral',
                'komponen'       => 'serum',
                'jumlah_diminta' => 0,
                'urgensi'        => 'santai',
            ])
            ->assertSessionHasErrors(['golongan', 'rhesus', 'komponen', 'jumlah_diminta', 'urgensi']);

        $this->assertSame(0, PermintaanDarah::count());
    }

    public function test_petugas_rs_tidak_dapat_melihat_atau_membatalkan_permintaan_rs_lain(): void
    {
        [, $petugasA] = $this->buatRsDanPetugas('RS A');
        [, $petugasB] = $this->buatRsDanPetugas('RS B');

        $this->actingAs($petugasA)->post(route('petugas.permintaan.store'), [
            'golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 1, 'urgensi' => 'normal',
        ]);
        $permintaanA = PermintaanDarah::firstOrFail();

        $this->actingAs($petugasB)->get(route('petugas.permintaan.show', $permintaanA))->assertForbidden();
        $this->actingAs($petugasB)->patch(route('petugas.permintaan.batal', $permintaanA))->assertForbidden();
        $this->assertSame('menunggu', $permintaanA->fresh()->status);
    }

    public function test_petugas_rs_dapat_membatalkan_permintaan_yang_masih_menunggu(): void
    {
        [, $petugas] = $this->buatRsDanPetugas();
        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'wb', 'jumlah_diminta' => 2, 'urgensi' => 'normal',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($petugas)
            ->patch(route('petugas.permintaan.batal', $permintaan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('dibatalkan', $permintaan->fresh()->status);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_dibatalkan', 'entitas_id' => $permintaan->id]);
    }

    // ---------------------------------------------------------------- verifikasi & alokasi FEFO oleh Admin PMI

    public function test_admin_pmi_menyetujui_permintaan_dan_mengalokasikan_kantong_urut_fefo(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        // Buat 3 kantong O+ PRC dengan tanggal kedaluwarsa berbeda (paling dekat harus dipilih dulu)
        $kJauh  = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc'], 25);
        $kDekat = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc'], 3);
        $kTengah = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc'], 10);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 2, 'urgensi' => 'segera',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), [
                'mode'        => 'otomatis',
                'catatan_pmi' => 'Siap diambil di loket UTD',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $permintaan->refresh();
        $this->assertSame('disetujui', $permintaan->status);
        $this->assertSame(2, $permintaan->jumlah_dialokasikan);
        $this->assertSame($admin->id, $permintaan->diproses_oleh);

        // Pastikan 2 kantong dengan kedaluwarsa terdekat (kDekat dan kTengah) menjadi reserved
        $this->assertSame('reserved', $kDekat->fresh()->status);
        $this->assertSame('reserved', $kTengah->fresh()->status);
        $this->assertSame('ready', $kJauh->fresh()->status);

        // Stok siap pakai berkurang dari 3 menjadi 1
        $this->assertSame(1, KantongDarah::siapPakai()->where('golongan', 'O')->count());

        $alokasiIds = AlokasiPermintaan::where('permintaan_id', $permintaan->id)->pluck('kantong_id')->all();
        $this->assertSame([$kDekat->id, $kTengah->id], $alokasiIds);

        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_disetujui', 'entitas_id' => $permintaan->id]);
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_disetujui')->count());
    }

    public function test_alokasi_gagal_jika_stok_ready_tidak_mencukupi(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        // Hanya 1 kantong tersedia, sementara diminta 3
        $satu = $this->kantong(['golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc'], 15);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc', 'jumlah_diminta' => 3, 'urgensi' => 'darurat',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), ['mode' => 'otomatis'])
            ->assertSessionHasErrors('stok');

        $this->assertSame('menunggu', $permintaan->fresh()->status);
        $this->assertSame('ready', $satu->fresh()->status);
        $this->assertSame(0, AlokasiPermintaan::count());
    }

    public function test_alokasi_manual_menolak_jumlah_atau_golongan_tidak_sesuai(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $kCocok = $this->kantong(['golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc'], 10);
        $kBeda  = $this->kantong(['golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'prc'], 10);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 1, 'urgensi' => 'normal',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        // Pilih kantong golongan berbeda -> ditolak
        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), [
                'mode'        => 'manual',
                'kantong_ids' => [$kBeda->id],
            ])
            ->assertSessionHasErrors('kantong_ids');

        // Pilih 2 kantong padahal diminta 1 -> ditolak
        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), [
                'mode'        => 'manual',
                'kantong_ids' => [$kCocok->id, $kBeda->id],
            ])
            ->assertSessionHasErrors('kantong_ids');

        $this->assertSame('menunggu', $permintaan->fresh()->status);
    }

    public function test_admin_pmi_dapat_menolak_permintaan_dengan_alasan_wajib(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'O', 'rhesus' => 'neg', 'komponen' => 'tc', 'jumlah_diminta' => 2, 'urgensi' => 'normal',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        // Tanpa alasan penolakan -> gagal
        $this->actingAs($admin)
            ->post(route('admin.permintaan.tolak', $permintaan), ['alasan_penolakan' => ''])
            ->assertSessionHasErrors('alasan_penolakan');

        // Dengan alasan penolakan -> berhasil
        $this->actingAs($admin)
            ->post(route('admin.permintaan.tolak', $permintaan), [
                'alasan_penolakan' => 'Stok TC O- sedang kosong.',
                'catatan_pmi'      => 'Hubungi kembali besok.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $permintaan->refresh();
        $this->assertSame('ditolak', $permintaan->status);
        $this->assertSame('Stok TC O- sedang kosong.', $permintaan->alasan_penolakan);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_ditolak', 'entitas_id' => $permintaan->id]);
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_ditolak')->count());
    }

    // ---------------------------------------------------------------- kontrol akses

    public function test_hak_akses_halaman_permintaan_darah_sesuai_peran(): void
    {
        $admin    = $this->akun('admin_pmi');
        [, $rs]   = $this->buatRsDanPetugas();
        $pendonor = $this->akun('pendonor');

        // Tamu diarahkan ke login
        $this->get(route('petugas.permintaan.index'))->assertRedirect(route('login'));
        $this->get(route('admin.permintaan.index'))->assertRedirect(route('login'));

        // Pendonor dilarang akses portal RS maupun Admin
        $this->actingAs($pendonor)->get(route('petugas.permintaan.index'))->assertForbidden();
        $this->actingAs($pendonor)->get(route('admin.permintaan.index'))->assertForbidden();

        // Petugas RS dilarang akses halaman verifikasi Admin
        $this->actingAs($rs)->get(route('admin.permintaan.index'))->assertForbidden();

        // Admin PMI dilarang akses halaman pengajuan Petugas RS
        $this->actingAs($admin)->get(route('petugas.permintaan.create'))->assertForbidden();
    }
}
