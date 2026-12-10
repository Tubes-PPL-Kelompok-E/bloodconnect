<?php

namespace Tests\Feature;

use App\Models\Instansi;
use App\Models\LogTransaksi;
use App\Models\Notifikasi;
use App\Models\PanggilanPendonor;
use App\Models\PermintaanDarah;
use App\Services\PanggilanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perbaikan hasil peninjauan Sprint 2: tarik panggilan dan pencatatan pembatalan permintaan. */
class PerbaikanSprint2Test extends TestCase
{
    use RefreshDatabase, Concerns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
    }

    private function panggilan($pendonor, $pengirim = null, array $o = []): PanggilanPendonor
    {
        return PanggilanPendonor::create($o + [
            'pendonor_id' => $pendonor->id, 'golongan' => 'O', 'rhesus' => 'pos', 'pesan' => 'Stok O+ menipis',
            'status' => 'terkirim', 'dikirim_pada' => now(), 'dibuat_oleh' => $pengirim?->id,
        ]);
    }

    // ---------- Panggilan pendonor: tarik

    public function test_admin_menarik_panggilan_yang_belum_dijawab_dan_pendonor_diberi_tahu(): void
    {
        $admin = $this->akun('admin_pmi');
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun), $admin);

        $this->actingAs($admin)->delete(route('admin.panggilan.tarik', $c))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('ditarik', $c->fresh()->status);
        $this->assertTrue(Notifikasi::where('user_id', $akun->id)->where('judul', 'like', '%ditarik')->exists());
        $this->assertTrue(LogTransaksi::where('aksi', 'panggilan_ditarik')->where('entitas_id', $c->id)->exists());
    }

    public function test_panggilan_yang_sudah_dijawab_atau_ditarik_tidak_bisa_ditarik(): void
    {
        $admin = $this->akun('admin_pmi');
        $p = $this->pendonor();
        $dijawab = $this->panggilan($p, $admin, ['status' => 'bersedia', 'direspons_pada' => now()]);
        $ditarik = $this->panggilan($p, $admin, ['status' => 'ditarik']);

        $this->actingAs($admin)->delete(route('admin.panggilan.tarik', $dijawab))->assertSessionHasErrors('panggilan');
        $this->delete(route('admin.panggilan.tarik', $ditarik))->assertSessionHasErrors('panggilan');
        $this->assertSame('bersedia', $dijawab->fresh()->status);
    }

    public function test_pendonor_tidak_bisa_menjawab_panggilan_yang_sudah_ditarik(): void
    {
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun), null, ['status' => 'ditarik']);

        $this->actingAs($akun)->get(route('pendonor.panggilan.show', $c))->assertOk()->assertSee('sudah ditarik');
        $this->post(route('pendonor.panggilan.respons', $c), ['jawaban' => 'bersedia'])->assertSessionHasErrors('jawaban');
        $this->assertSame('ditarik', $c->fresh()->status);
    }

    public function test_pendonor_dengan_panggilan_ditarik_bisa_dipanggil_lagi(): void
    {
        $admin = $this->akun('admin_pmi');
        $p = $this->pendonor(['golongan' => 'O', 'rhesus' => 'pos']);
        $this->panggilan($p, $admin, ['status' => 'ditarik']);

        $layanan = app(PanggilanService::class);
        $this->assertTrue($layanan->cariPendonorSesuai('O', 'pos')->contains('id', $p->id));
        $this->assertSame(1, $layanan->kirim([$p->id], 'O', 'pos', 'Stok O+ menipis lagi', $admin));
    }

    public function test_hanya_admin_pmi_boleh_menarik_panggilan(): void
    {
        $c = $this->panggilan($this->pendonor());

        $this->actingAs($this->akun('pendonor'))->delete(route('admin.panggilan.tarik', $c))->assertForbidden();
        $this->actingAs($this->akun('petugas_rs'))->delete(route('admin.panggilan.tarik', $c))->assertForbidden();
        $this->assertSame('terkirim', $c->fresh()->status);
    }

    public function test_rekap_panggilan_menampilkan_tombol_tarik_hanya_untuk_yang_belum_dijawab(): void
    {
        $admin = $this->akun('admin_pmi');
        $this->panggilan($this->pendonor(['nama' => 'Belum Jawab']), $admin);
        $this->panggilan($this->pendonor(['nama' => 'Sudah Jawab']), $admin, ['status' => 'bersedia', 'direspons_pada' => now()]);

        $html = $this->actingAs($admin)->get(route('admin.panggilan'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'admin/panggilan/'));
    }

    // ---------- Permintaan darah: pembatalan oleh RS

    public function test_pembatalan_oleh_rs_tercatat_sebagai_dibatalkan_bukan_ditolak(): void
    {
        $rs = Instansi::create(['kode' => 'RS-A', 'nama' => 'RS Alpha', 'tipe' => 'rumah_sakit', 'alamat' => 'x', 'kota' => 'Jakarta']);
        $petugas = $this->akun('petugas_rs', 'RS Alpha');
        $p = PermintaanDarah::buat([
            'instansi_id' => $rs->id, 'nama_pasien' => 'Pasien', 'no_rm' => 'RM-1', 'golongan' => 'A', 'rhesus' => 'pos',
            'komponen' => 'prc', 'jumlah' => 2, 'prioritas' => 'rutin', 'status' => 'menunggu', 'diajukan_pada' => now(),
        ]);

        $this->actingAs($petugas)->patch(route('rs.permintaan.batalkan', $p))->assertSessionHasNoErrors();

        $this->assertSame('dibatalkan', $p->fresh()->status);
        $this->assertTrue(LogTransaksi::where('aksi', 'permintaan_dibatalkan')->where('entitas_id', $p->id)->exists());
        $this->assertFalse(LogTransaksi::where('aksi', 'permintaan_ditolak')->where('entitas_id', $p->id)->exists());
    }
}
