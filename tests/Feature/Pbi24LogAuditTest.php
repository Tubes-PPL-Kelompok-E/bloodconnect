<?php

namespace Tests\Feature;

use App\Models\CatatanTinjauan;
use App\Models\LogTransaksi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;
use ZipArchive;

/** Log audit: filter, detail, ekspor, dan catatan tinjauan. */
class Pbi24LogAuditTest extends TestCase
{
    use Concerns, RefreshDatabase;

    private function admin()
    {
        $this->seedPeran();

        return $this->akun('admin_pmi');
    }

    public function test_hanya_admin_pmi_boleh_membuka_log(): void
    {
        $this->seedPeran();
        $this->get(route('admin.log'))->assertRedirect();
        $this->actingAs($this->akun('petugas_rs'))->get(route('admin.log'))->assertForbidden();
        $this->actingAs($this->akun('pendonor'))->get(route('admin.log'))->assertForbidden();
    }

    public function test_log_terbaru_tampil_dan_filter_bekerja(): void
    {
        $a = $this->admin();
        LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Kantong ALFA masuk.', ['user' => $a]);
        LogTransaksi::catat('permintaan_diajukan', 'permintaan', 2, 'Permintaan BETA diajukan.', ['user' => null]);

        $this->actingAs($a)->get(route('admin.log'))->assertOk()->assertSee('Kantong ALFA masuk.')->assertSee('Permintaan BETA diajukan.');
        $this->actingAs($a)->get(route('admin.log', ['aksi' => 'kantong_masuk']))->assertSee('ALFA')->assertDontSee('BETA');
        $this->actingAs($a)->get(route('admin.log', ['entitas' => 'permintaan']))->assertSee('BETA')->assertDontSee('ALFA');
        $this->actingAs($a)->get(route('admin.log', ['pengguna' => 'admin_pmi']))->assertSee('ALFA')->assertDontSee('BETA');
    }

    public function test_filter_rentang_tanggal(): void
    {
        $a = $this->admin();
        LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Log LAMA.', ['waktu' => now()->subDays(40)]);
        LogTransaksi::catat('kantong_masuk', 'kantong', 2, 'Log BARU.');

        $this->actingAs($a)->get(route('admin.log', ['dari' => now()->subDays(5)->toDateString()]))
            ->assertSee('Log BARU.')->assertDontSee('Log LAMA.');
        $this->actingAs($a)->get(route('admin.log', ['dari' => now()->toDateString(), 'sampai' => now()->subDay()->toDateString()]))
            ->assertSessionHasErrors('sampai');
    }

    public function test_tidak_ada_data_menampilkan_pesan_kosong(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('admin.log', ['pengguna' => 'tidak-ada-orang-ini']))->assertSee('Data log tidak ditemukan');
    }

    public function test_detail_menampilkan_nilai_sebelum_sesudah_dan_ip(): void
    {
        $a = $this->admin();
        $l = LogTransaksi::catat('batas_minimum_diubah', 'batas_minimum', 1, 'Batas diubah.', ['lama' => ['prc' => 30], 'baru' => ['prc' => 40], 'user' => $a]);

        $this->actingAs($a)->get(route('admin.log.show', $l))->assertOk()
            ->assertSee('Nilai sebelum')->assertSee('"prc": 30')->assertSee('"prc": 40')->assertSee('Alamat IP');
    }

    public function test_log_tidak_dapat_diubah_atau_dihapus_dari_antarmuka_maupun_basis_data(): void
    {
        $a = $this->admin();
        $l = LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Tetap.', ['user' => $a]);

        // Tidak ada rute ubah/hapus.
        $this->actingAs($a)->delete('/admin/log-audit/' . $l->id)->assertStatus(405);
        $this->actingAs($a)->put('/admin/log-audit/' . $l->id)->assertStatus(405);

        // Model menolak.
        try { $l->update(['ringkasan' => 'x']); $this->fail('update harus ditolak'); } catch (LogicException) { $this->assertTrue(true); }
        try { $l->delete(); $this->fail('delete harus ditolak'); } catch (LogicException) { $this->assertTrue(true); }

        if (DB::getDriverName() === 'pgsql') {
            $this->expectException(\Illuminate\Database\QueryException::class);
            DB::table('log_transaksi')->where('id', $l->id)->update(['ringkasan' => 'x']);
        }
    }

    public function test_catatan_tinjauan_tersimpan_dan_tambah_saja(): void
    {
        $a = $this->admin();
        $l = LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Perlu ditinjau.', ['user' => $a]);

        $this->actingAs($a)->post(route('admin.log.catatan', $l), ['catatan' => 'Sudah dicocokkan dengan berita acara.'])->assertSessionHas('success');
        $this->assertDatabaseHas('catatan_tinjauan', ['log_id' => $l->id, 'catatan' => 'Sudah dicocokkan dengan berita acara.']);
        $this->actingAs($a)->get(route('admin.log.show', $l))->assertSee('Sudah dicocokkan dengan berita acara.');
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'catatan_tinjauan', 'entitas_id' => $l->id]);

        $c = CatatanTinjauan::first();
        try { $c->update(['catatan' => 'diubah']); $this->fail(); } catch (LogicException) { $this->assertTrue(true); }
        try { $c->delete(); $this->fail(); } catch (LogicException) { $this->assertTrue(true); }
    }

    public function test_catatan_kosong_ditolak(): void
    {
        $a = $this->admin();
        $l = LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'x', ['user' => $a]);
        $this->actingAs($a)->post(route('admin.log.catatan', $l), ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->assertSame(0, CatatanTinjauan::count());
    }

    public function test_pgsql_trigger_menolak_ubah_catatan_tinjauan(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Trigger khusus PostgreSQL.');
        }
        $a = $this->admin();
        $l = LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'x', ['user' => $a]);
        $c = CatatanTinjauan::create(['log_id' => $l->id, 'catatan' => 'a', 'created_at' => now()]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('catatan_tinjauan')->where('id', $c->id)->delete();
    }

    public function test_ekspor_csv_sesuai_filter_dan_dicatat(): void
    {
        $a = $this->admin();
        LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Masuk ALFA.', ['user' => $a]);
        LogTransaksi::catat('permintaan_diajukan', 'permintaan', 2, 'Minta BETA.', ['user' => $a]);

        $r = $this->actingAs($a)->get(route('admin.log.ekspor', ['format' => 'csv', 'aksi' => 'kantong_masuk']));
        $r->assertOk()->assertDownload();
        $isi = $r->streamedContent();
        $this->assertStringContainsString('Masuk ALFA.', $isi);
        $this->assertStringNotContainsString('Minta BETA.', $isi);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'log_diekspor']);
    }

    public function test_ekspor_xlsx_adalah_berkas_zip_valid(): void
    {
        $a = $this->admin();
        LogTransaksi::catat('kantong_masuk', 'kantong', 1, 'Masuk ALFA.', ['user' => $a]);

        $r = $this->actingAs($a)->get(route('admin.log.ekspor', ['format' => 'xlsx']));
        $r->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'x') . '.xlsx';
        file_put_contents($tmp, $r->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($tmp);
    }

    public function test_ekspor_melebihi_batas_diminta_mempersempit(): void
    {
        $a = $this->admin();
        config(['bloodconnect.batas_ekspor_log' => 2]);
        foreach (range(1, 3) as $i) {
            LogTransaksi::catat('kantong_masuk', 'kantong', $i, "Baris $i.", ['user' => $a]);
        }

        $this->actingAs($a)->from(route('admin.log'))->get(route('admin.log.ekspor', ['format' => 'csv']))
            ->assertRedirect(route('admin.log'))->assertSessionHasErrors('ekspor');
        $this->assertDatabaseMissing('log_transaksi', ['aksi' => 'log_diekspor']);
    }

    public function test_ekspor_tanpa_data_ditolak(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->from(route('admin.log'))->get(route('admin.log.ekspor', ['format' => 'csv', 'pengguna' => 'zzz-tidak-ada']))
            ->assertSessionHasErrors('ekspor');
    }

    public function test_format_ekspor_tidak_dikenal_404(): void
    {
        $this->actingAs($this->admin())->get('/admin/log-audit/ekspor/pdf')->assertNotFound();
    }
}
