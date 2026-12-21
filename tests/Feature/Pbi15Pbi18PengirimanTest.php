<?php

namespace Tests\Feature;

use App\Models\Instansi;
use App\Models\PermintaanDarah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Alokasi sebagian, timeline pengiriman, estimasi tiba, suhu, dan kantong bermasalah. */
class Pbi15Pbi18PengirimanTest extends TestCase
{
    use Concerns, RefreshDatabase;

    private Instansi $rs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
        $this->rs = Instansi::create(['kode' => 'RS-T', 'nama' => 'RS Uji', 'tipe' => 'rumah_sakit', 'alamat' => 'x', 'kota' => 'Jakarta']);
    }

    private function permintaan(int $jumlah = 3, array $o = []): PermintaanDarah
    {
        return PermintaanDarah::create($o + [
            'kode' => PermintaanDarah::generateKode(), 'instansi_id' => $this->rs->id, 'nama_pasien' => 'Pasien', 'no_rm' => 'RM1',
            'golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'jumlah' => $jumlah, 'prioritas' => 'rutin',
            'status' => 'menunggu', 'diajukan_pada' => now(),
        ]);
    }

    private function petugasRs()
    {
        return $this->akun('petugas_rs', 'RS Uji');
    }

    private array $kurir = ['kurir_nama' => 'Andi', 'kurir_kendaraan' => 'B 1 PMI'];

    // ---- alokasi sebagian ----

    public function test_stok_kurang_tanpa_opsi_sebagian_ditolak_dan_menawarkan_opsi(): void
    {
        $this->kantong(); $this->kantong();
        $p = $this->permintaan(3);

        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir)
            ->assertSessionHasErrors('permintaan');
        $this->assertStringContainsString('alokasi sebagian', session('errors')->first('permintaan'));
        $this->assertSame('menunggu', $p->fresh()->status);
        $this->assertSame(0, $p->kantong()->count());
    }

    public function test_alokasi_sebagian_mengirim_yang_tersedia_dengan_urutan_fefo(): void
    {
        $lama = $this->kantong([], 3);
        $baru = $this->kantong([], 20);
        $p = $this->permintaan(3);
        $rs = $this->petugasRs();

        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir + ['sebagian' => 1])
            ->assertSessionHas('saran_panggilan', ['golongan' => 'A', 'rhesus' => 'pos']);

        $p->refresh();
        $this->assertSame('dalam_perjalanan', $p->status);
        $this->assertSame(2, $p->jumlah_dialokasi);
        $this->assertTrue($p->sebagian());
        $this->assertSame(['reserved', 'reserved'], [$lama->fresh()->status, $baru->fresh()->status]);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_sebagian', 'entitas_id' => $p->id]);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $rs->id, 'judul' => 'Permintaan disetujui sebagian']);
    }

    public function test_alokasi_sebagian_tanpa_stok_sama_sekali_tetap_ditolak(): void
    {
        $p = $this->permintaan(2);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir + ['sebagian' => 1])
            ->assertSessionHasErrors('permintaan');
        $this->assertSame('menunggu', $p->fresh()->status);
    }

    public function test_stok_cukup_dialokasikan_penuh_dan_jumlah_dialokasi_tercatat(): void
    {
        $this->kantong(); $this->kantong(); $this->kantong();
        $p = $this->permintaan(2);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir)->assertSessionHas('success');
        $this->assertSame(2, $p->fresh()->jumlah_dialokasi);
        $this->assertFalse($p->fresh()->sebagian());
        $this->assertDatabaseMissing('log_transaksi', ['aksi' => 'permintaan_sebagian']);
    }

    // ---- timeline + estimasi tiba ----

    public function test_estimasi_tiba_dan_waktu_berangkat_tersimpan(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir + ['estimasi_menit' => 90]);
        $p->refresh();
        $this->assertNotNull($p->berangkat_pada);
        $this->assertEqualsWithDelta(90, $p->berangkat_pada->diffInMinutes($p->estimasi_tiba_pada), 1);
    }

    public function test_estimasi_bawaan_60_menit_dan_batas_validasi(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $admin = $this->akun('admin_pmi');
        $this->actingAs($admin)->post(route('admin.permintaan.validasi', $p), $this->kurir + ['estimasi_menit' => 1])->assertSessionHasErrors('estimasi_menit');
        $this->actingAs($admin)->post(route('admin.permintaan.validasi', $p), $this->kurir);
        $this->assertEqualsWithDelta(60, $p->fresh()->berangkat_pada->diffInMinutes($p->fresh()->estimasi_tiba_pada), 1);
    }

    public function test_halaman_rs_menampilkan_timeline_estimasi_data_kurir_dan_polling_30_detik(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir);

        $r = $this->actingAs($this->petugasRs())->get(route('rs.permintaan.show', $p));
        $r->assertOk()->assertSee('Disetujui &amp; kantong dialokasikan', false)->assertSee('Estimasi tiba')->assertSee('Andi')
            ->assertSee('data-polling="30"', false);
    }

    public function test_timeline_selesai_tidak_lagi_melakukan_polling(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir);
        $this->actingAs($this->petugasRs())->post(route('rs.permintaan.konfirmasi', $p))->assertSessionHas('success');
        $this->get(route('rs.permintaan.show', $p))->assertSee('data-polling="0"', false)->assertSee('Diterima RS');
    }

    public function test_menunggu_persetujuan_hanya_menampilkan_tahap_diajukan(): void
    {
        $p = $this->permintaan(1);
        $this->actingAs($this->petugasRs())->get(route('rs.permintaan.show', $p))->assertSee('Diajukan')->assertSee('data-polling="30"', false);
    }

    public function test_rs_lain_tidak_bisa_melihat_pengiriman(): void
    {
        $p = $this->permintaan(1);
        $lain = $this->akun('petugas_rs', 'RS Lain');
        Instansi::create(['kode' => 'RS-L', 'nama' => 'RS Lain', 'tipe' => 'rumah_sakit', 'alamat' => 'y', 'kota' => 'Bandung']);
        $this->actingAs($lain)->get(route('rs.permintaan.show', $p))->assertForbidden();
    }

    public function test_suhu_di_luar_rentang_memicu_peringatan_notifikasi_dan_log(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $admin = $this->akun('admin_pmi');
        $this->actingAs($admin)->post(route('admin.permintaan.validasi', $p), $this->kurir);

        $this->actingAs($admin)->patch(route('admin.permintaan.lacak', $p), ['suhu_cold_box' => 14.5, 'posisi_terakhir' => 'Tol Cawang'])
            ->assertSessionHas('warning');
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'suhu_di_luar_rentang', 'entitas_id' => $p->id]);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $admin->id, 'jenis' => 'peringatan']);

        $this->actingAs($this->petugasRs())->get(route('rs.permintaan.show', $p))->assertSee('Di luar rentang aman');
    }

    public function test_suhu_normal_tidak_memicu_peringatan(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $admin = $this->akun('admin_pmi');
        $this->actingAs($admin)->post(route('admin.permintaan.validasi', $p), $this->kurir);
        $this->actingAs($admin)->patch(route('admin.permintaan.lacak', $p), ['suhu_cold_box' => 5.0])->assertSessionMissing('warning');
        $this->assertDatabaseMissing('log_transaksi', ['aksi' => 'suhu_di_luar_rentang']);
    }

    // ---- kantong bermasalah saat penerimaan ----

    public function test_laporan_kantong_bermasalah_tidak_menyelesaikan_pengiriman(): void
    {
        $k = $this->kantong();
        $p = $this->permintaan(1);
        $admin = $this->akun('admin_pmi');
        $this->actingAs($admin)->post(route('admin.permintaan.validasi', $p), $this->kurir);

        $this->actingAs($this->petugasRs())->post(route('rs.permintaan.konfirmasi', $p), ['kondisi' => 'bermasalah', 'catatan' => 'Kantong bocor'])
            ->assertSessionHas('warning');

        $p->refresh();
        $this->assertSame('dalam_perjalanan', $p->status);
        $this->assertTrue($p->kondisi_bermasalah);
        $this->assertSame('Kantong bocor', $p->catatan_penerimaan);
        $this->assertSame('reserved', $k->fresh()->status);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'penerimaan_bermasalah', 'entitas_id' => $p->id]);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $admin->id, 'judul' => "Penerimaan bermasalah: {$p->kode}"]);
        $this->actingAs($admin)->get(route('admin.permintaan'))->assertSee('Kantong bocor');
    }

    public function test_laporan_bermasalah_wajib_catatan(): void
    {
        $this->kantong();
        $p = $this->permintaan(1);
        $this->actingAs($this->akun('admin_pmi'))->post(route('admin.permintaan.validasi', $p), $this->kurir);
        $this->actingAs($this->petugasRs())->post(route('rs.permintaan.konfirmasi', $p), ['kondisi' => 'bermasalah'])->assertSessionHasErrors('catatan');
        $this->assertFalse($p->fresh()->kondisi_bermasalah);
    }

    public function test_laporan_bermasalah_ditolak_bila_belum_dalam_perjalanan(): void
    {
        $p = $this->permintaan(1);
        $this->actingAs($this->petugasRs())->post(route('rs.permintaan.konfirmasi', $p), ['kondisi' => 'bermasalah', 'catatan' => 'x'])->assertSessionHasErrors('permintaan');
        $this->assertFalse($p->fresh()->kondisi_bermasalah);
    }
}
