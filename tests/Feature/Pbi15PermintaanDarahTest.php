<?php

namespace Tests\Feature;

use App\Models\AlokasiPermintaan;
use App\Models\Instansi;
use App\Models\KantongDarah;
use App\Models\Notifikasi;
use App\Models\PermintaanDarah;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-15: Pengajuan permintaan darah oleh Petugas RS serta verifikasi,
 * alokasi kantong darah berbasis FEFO (penuh & sebagian), ubah alokasi,
 * pelepasan alokasi, pencegahan alokasi ganda, dan penolakan oleh Admin PMI.
 */
class Pbi15PermintaanDarahTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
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
        $petugas = $this->akun('petugas_rs', $namaRs);

        return [$rs, $petugas];
    }

    // ---------------------------------------------------------------- CREATE & READ oleh Petugas RS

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

        $this->actingAs($petugas)
            ->get(route('petugas.permintaan.show', $permintaan))
            ->assertOk()
            ->assertSee($permintaan->nomor_permintaan);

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

    // ---------------------------------------------------------------- CREATE ALOKASI FEFO (PENUH & SEBAGIAN)

    public function test_admin_pmi_menyetujui_permintaan_dan_mengalokasikan_kantong_urut_fefo(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $kJauh   = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc'], 25);
        $kDekat  = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc'], 3);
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
        $this->assertFalse($permintaan->isAlokasiSebagian());
        $this->assertSame($admin->id, $permintaan->diproses_oleh);

        $this->assertSame('reserved', $kDekat->fresh()->status);
        $this->assertSame('reserved', $kTengah->fresh()->status);
        $this->assertSame('ready', $kJauh->fresh()->status);

        $this->assertSame(1, KantongDarah::siapPakai()->where('golongan', 'O')->count());

        $alokasiIds = AlokasiPermintaan::where('permintaan_id', $permintaan->id)->pluck('kantong_id')->all();
        $this->assertSame([$kDekat->id, $kTengah->id], $alokasiIds);

        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_disetujui', 'entitas_id' => $permintaan->id]);
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_disetujui')->count());
    }

    public function test_alokasi_sebagian_bila_stok_ready_kurang_dari_jumlah_diminta(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        // Hanya tersedia 2 kantong AB- PRC, sedangkan diminta 4 kantong
        $k1 = $this->kantong(['golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc'], 4);
        $k2 = $this->kantong(['golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc'], 12);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc', 'jumlah_diminta' => 4, 'urgensi' => 'darurat',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), ['mode' => 'otomatis'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $permintaan->refresh();
        $this->assertSame('disetujui', $permintaan->status);
        $this->assertSame(4, $permintaan->jumlah_diminta);
        $this->assertSame(2, $permintaan->jumlah_dialokasikan);
        $this->assertTrue($permintaan->isAlokasiSebagian());

        $this->assertSame('reserved', $k1->fresh()->status);
        $this->assertSame('reserved', $k2->fresh()->status);
        $this->assertSame(2, AlokasiPermintaan::where('permintaan_id', $permintaan->id)->count());
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_disetujui')->count());
    }

    public function test_alokasi_gagal_jika_stok_ready_kosong(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'AB', 'rhesus' => 'neg', 'komponen' => 'prc', 'jumlah_diminta' => 3, 'urgensi' => 'darurat',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $permintaan), ['mode' => 'otomatis'])
            ->assertSessionHasErrors('stok');

        $this->assertSame('menunggu', $permintaan->fresh()->status);
        $this->assertSame(0, AlokasiPermintaan::count());
    }

    public function test_alokasi_manual_menolak_jumlah_melebihi_diminta_atau_golongan_tidak_sesuai(): void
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

    // ---------------------------------------------------------------- UPDATE & DELETE ALOKASI

    public function test_admin_pmi_dapat_mengubah_alokasi_ganti_kantong(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $k1 = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc', 'lokasi_simpan' => 'Cold Room A'], 5);
        $k2 = $this->kantong(['golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc', 'lokasi_simpan' => 'Cold Room B'], 15);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'O', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 1, 'urgensi' => 'normal',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        // Alokasikan k1 (FEFO)
        $this->actingAs($admin)->post(route('admin.permintaan.setujui', $permintaan), ['mode' => 'otomatis']);
        $alokasi = AlokasiPermintaan::where('permintaan_id', $permintaan->id)->firstOrFail();
        $this->assertSame($k1->id, $alokasi->kantong_id);
        $this->assertSame('reserved', $k1->fresh()->status);

        // Ganti k1 dengan k2
        $this->actingAs($admin)
            ->put(route('admin.permintaan.ganti-kantong', $permintaan), [
                'alokasi_id'      => $alokasi->id,
                'kantong_baru_id' => $k2->id,
                'catatan'         => 'Ganti kemasan kantong',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('ready', $k1->fresh()->status);
        $this->assertSame('Cold Room A', $k1->fresh()->lokasi_simpan);
        $this->assertSame('reserved', $k2->fresh()->status);
        $this->assertSame($k2->id, $alokasi->fresh()->kantong_id);

        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_alokasi_diubah', 'entitas_id' => $permintaan->id]);
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_alokasi_diubah')->count());
    }

    public function test_admin_pmi_dapat_melepas_alokasi_dan_mengembalikan_kantong_ke_ready(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $k1 = $this->kantong(['golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'lokasi_simpan' => 'Kulkas 2'], 6);
        $k2 = $this->kantong(['golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'lokasi_simpan' => 'Kulkas 3'], 9);

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 2, 'urgensi' => 'segera',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)->post(route('admin.permintaan.setujui', $permintaan), ['mode' => 'otomatis']);
        $this->assertSame(2, AlokasiPermintaan::where('permintaan_id', $permintaan->id)->count());
        $this->assertSame('reserved', $k1->fresh()->status);
        $this->assertSame('reserved', $k2->fresh()->status);

        // Lepas alokasi (Delete detail alokasi & kembalikan kantong ke Ready)
        $this->actingAs($admin)
            ->post(route('admin.permintaan.lepas-alokasi', $permintaan), [
                'alasan' => 'Jadwal operasi ditunda RS',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $permintaan->refresh();
        $this->assertSame('menunggu', $permintaan->status);
        $this->assertSame(0, $permintaan->jumlah_dialokasikan);
        $this->assertSame(0, AlokasiPermintaan::where('permintaan_id', $permintaan->id)->count());

        $this->assertSame('ready', $k1->fresh()->status);
        $this->assertSame('Kulkas 2', $k1->fresh()->lokasi_simpan);
        $this->assertSame('ready', $k2->fresh()->status);
        $this->assertSame('Kulkas 3', $k2->fresh()->lokasi_simpan);

        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_alokasi_dilepas', 'entitas_id' => $permintaan->id]);
        $this->assertSame(1, Notifikasi::where('user_id', $petugas->id)->where('jenis', 'permintaan_alokasi_dilepas')->count());
    }

    // ---------------------------------------------------------------- PENCEGAHAN ALOKASI GANDA

    public function test_satu_kantong_tidak_dapat_teralokasi_dua_kali(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $k1 = $this->kantong(['golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'prc'], 4);
        $k2 = $this->kantong(['golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'prc'], 14);

        // Permintaan 1 mengambil k1
        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 1, 'urgensi' => 'darurat',
        ]);
        $req1 = PermintaanDarah::latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.permintaan.setujui', $req1), ['mode' => 'otomatis']);

        $this->assertSame('reserved', $k1->fresh()->status);
        $this->assertDatabaseHas('alokasi_permintaan', ['permintaan_id' => $req1->id, 'kantong_id' => $k1->id]);

        // Permintaan 2 tidak boleh mengalokasikan k1 lagi (baik manual maupun otomatis)
        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'B', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah_diminta' => 1, 'urgensi' => 'normal',
        ]);
        $req2 = PermintaanDarah::latest('id')->firstOrFail();

        // Percobaan pilih manual kantong k1 yang sudah teralokasi harus gagal
        $this->actingAs($admin)
            ->post(route('admin.permintaan.setujui', $req2), [
                'mode'        => 'manual',
                'kantong_ids' => [$k1->id],
            ])
            ->assertSessionHasErrors('kantong_ids');

        // Alokasi otomatis req2 harus mengambil k2, bukan k1
        $this->actingAs($admin)->post(route('admin.permintaan.setujui', $req2), ['mode' => 'otomatis']);
        $this->assertDatabaseHas('alokasi_permintaan', ['permintaan_id' => $req2->id, 'kantong_id' => $k2->id]);
        $this->assertSame(1, AlokasiPermintaan::where('kantong_id', $k1->id)->count());

        // Constraint UNIQUE di level database menolak duplikat kantong_id
        $this->expectException(QueryException::class);
        AlokasiPermintaan::create([
            'permintaan_id'     => $req2->id,
            'kantong_id'        => $k1->id,
            'dialokasikan_oleh' => $admin->id,
            'dialokasikan_pada' => now(),
        ]);
    }

    // ---------------------------------------------------------------- PENOLAKAN & KONTROL AKSES

    public function test_admin_pmi_dapat_menolak_permintaan_dengan_alasan_wajib(): void
    {
        $admin = $this->akun('admin_pmi');
        [, $petugas] = $this->buatRsDanPetugas();

        $this->actingAs($petugas)->post(route('petugas.permintaan.store'), [
            'golongan' => 'O', 'rhesus' => 'neg', 'komponen' => 'tc', 'jumlah_diminta' => 2, 'urgensi' => 'normal',
        ]);
        $permintaan = PermintaanDarah::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.permintaan.tolak', $permintaan), ['alasan_penolakan' => ''])
            ->assertSessionHasErrors('alasan_penolakan');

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

    public function test_hak_akses_halaman_permintaan_darah_sesuai_peran(): void
    {
        $admin    = $this->akun('admin_pmi');
        [, $rs]   = $this->buatRsDanPetugas();
        $pendonor = $this->akun('pendonor');

        $this->get(route('petugas.permintaan.index'))->assertRedirect(route('login'));
        $this->get(route('admin.permintaan.index'))->assertRedirect(route('login'));

        $this->actingAs($pendonor)->get(route('petugas.permintaan.index'))->assertForbidden();
        $this->actingAs($pendonor)->get(route('admin.permintaan.index'))->assertForbidden();

        $this->actingAs($rs)->get(route('admin.permintaan.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('petugas.permintaan.create'))->assertForbidden();
    }
}
