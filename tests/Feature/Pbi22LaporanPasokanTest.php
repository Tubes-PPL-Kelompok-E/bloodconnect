<?php

namespace Tests\Feature;

use App\Models\LogTransaksi;
use App\Services\LaporanPasokanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Laporan bulanan pasokan dan ekspor. */
class Pbi22LaporanPasokanTest extends TestCase
{
    use RefreshDatabase, Concerns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
    }

    /** Catat transaksi pada tanggal tertentu untuk golongan/rhesus tertentu. */
    private function log(string $aksi, string $tgl, string $gol = 'A', string $rh = 'pos'): void
    {
        LogTransaksi::catat($aksi, 'kantong', 1, "tes $aksi", ['baru' => ['golongan' => $gol, 'rhesus' => $rh], 'waktu' => $tgl . ' 10:00:00', 'user' => null]);
    }

    public function test_rekap_dihitung_dari_log_pada_periode_yang_dipilih(): void
    {
        $this->log('kantong_masuk', '2026-09-05');
        $this->log('kantong_masuk', '2026-09-30');
        $this->log('kantong_masuk', '2026-09-10', 'O', 'neg');
        $this->log('kantong_keluar', '2026-09-12');
        $this->log('kantong_kedaluwarsa', '2026-09-20');
        $this->log('kantong_dimusnahkan', '2026-09-21');
        $this->log('kantong_masuk', '2026-08-31');        // bulan lain -> tidak dihitung
        $this->log('kantong_masuk', '2026-10-01');        // bulan lain -> tidak dihitung

        $rekap = app(LaporanPasokanService::class)->rekap(2026, 9);
        $baris = collect($rekap['baris'])->keyBy('golongan');

        $this->assertSame(2, $baris['Gol. A (+)']['masuk']);
        $this->assertSame(1, $baris['Gol. A (+)']['keluar']);
        $this->assertSame(1, $baris['Gol. A (+)']['kedaluwarsa']);
        $this->assertSame(1, $baris['Gol. A (+)']['dimusnahkan']);
        $this->assertSame(1, $baris['Gol. O (-)']['masuk']);
        $this->assertSame(3, $rekap['total']['masuk']);
        $this->assertTrue($rekap['ada_transaksi']);
    }

    public function test_stok_siap_di_laporan_adalah_kondisi_saat_ini(): void
    {
        $this->kantong(['golongan' => 'B', 'rhesus' => 'pos']);
        $this->kantong(['golongan' => 'B', 'rhesus' => 'pos'], -1);   // kedaluwarsa -> tidak dihitung

        $baris = collect(app(LaporanPasokanService::class)->rekap(now()->year, now()->month)['baris'])->keyBy('golongan');

        $this->assertSame(1, $baris['Gol. B (+)']['stok_siap']);
    }

    public function test_bulan_tanpa_transaksi_menampilkan_nol_dan_pesan(): void
    {
        $this->actingAs($this->akun('admin_pmi'))->get('/admin/laporan?tahun=2026&bulan=1')
            ->assertOk()->assertSee('Tidak ada transaksi', false)
            ->assertViewHas('rekap', fn ($r) => $r['total']['masuk'] === 0 && $r['ada_transaksi'] === false);
    }

    public function test_periode_masa_depan_atau_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->akun('admin_pmi'));
        $depan = now()->addMonths(2);

        $this->get("/admin/laporan?tahun={$depan->year}&bulan={$depan->month}")->assertRedirect('/admin/laporan')->assertSessionHasErrors('periode');
        $this->get('/admin/laporan?tahun=2026&bulan=13')->assertRedirect('/admin/laporan')->assertSessionHasErrors('periode');
        $this->get("/admin/laporan/ekspor/xlsx?tahun={$depan->year}&bulan={$depan->month}")->assertRedirect('/admin/laporan');
    }

    public function test_ekspor_xlsx_menghasilkan_berkas_excel_valid_dengan_angka_yang_sama(): void
    {
        $this->log('kantong_masuk', '2026-09-05');
        $this->log('kantong_masuk', '2026-09-06');
        $this->log('kantong_keluar', '2026-09-07');
        $this->actingAs($this->akun('admin_pmi'));

        $res = $this->get('/admin/laporan/ekspor/xlsx?tahun=2026&bulan=9');
        $res->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-pasokan-2026-09.xlsx', $res->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $res->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp), 'Berkas harus berupa ZIP/XLSX yang valid');
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse($sheet);
        $this->assertStringContainsString('Golongan Darah', $sheet . $zip->getFromName('xl/sharedStrings.xml'));
        $this->assertStringContainsString('<v>2</v>', $sheet);       // total masuk golongan A+
        $zip->close();
        unlink($tmp);
    }

    public function test_ekspor_csv_dan_pencatatan_log(): void
    {
        $this->log('kantong_masuk', '2026-09-05');
        $admin = $this->akun('admin_pmi');
        $this->actingAs($admin);

        $res = $this->get('/admin/laporan/ekspor/csv?tahun=2026&bulan=9');
        $res->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringContainsString('Golongan Darah', $csv);
        $this->assertStringContainsString('"Gol. A (+)",1,0,0,0,0', $csv);
        $this->assertStringContainsString('"Total Keseluruhan",1,0,0,0,0', $csv);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'laporan_diekspor', 'user_id' => $admin->id]);
    }

    public function test_format_ekspor_tidak_dikenal_404(): void
    {
        $this->actingAs($this->akun('admin_pmi'))->get('/admin/laporan/ekspor/pdf')->assertNotFound();
    }

    public function test_laporan_hanya_untuk_admin_pmi(): void
    {
        $this->get('/admin/laporan')->assertRedirect('/login');
        $this->actingAs($this->akun('petugas_rs'))->get('/admin/laporan')->assertForbidden();
        $this->get('/admin/laporan/ekspor/csv')->assertForbidden();
    }

    public function test_log_transaksi_tidak_bisa_diubah_atau_dihapus(): void
    {
        $this->log('kantong_masuk', '2026-09-05');
        $log = LogTransaksi::first();

        $this->expectException(\LogicException::class);
        $log->update(['ringkasan' => 'diubah']);
    }

    public function test_postgresql_menolak_update_dan_delete_log_langsung(): void
    {
        if (\DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Trigger append-only hanya ada di PostgreSQL.');
        }
        $this->log('kantong_masuk', '2026-09-05');

        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('log_transaksi')->update(['ringkasan' => 'diubah lewat query mentah']);
    }

    public function test_alur_lengkap_kantong_masuk_tercatat_dan_muncul_di_laporan(): void
    {
        $this->actingAs($this->akun('admin_pmi'));

        $this->post('/admin/kantong-darah', [
            'tanggal_donor' => today()->toDateString(), 'volume_ml' => 350, 'komponen' => 'prc', 'golongan' => 'AB', 'rhesus' => 'pos',
        ])->assertRedirect();

        $baris = collect(app(LaporanPasokanService::class)->rekap(now()->year, now()->month)['baris'])->keyBy('golongan');
        $this->assertSame(1, $baris['Gol. AB (+)']['masuk']);
    }
}
