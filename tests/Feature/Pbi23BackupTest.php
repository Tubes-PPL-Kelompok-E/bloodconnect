<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Backup basis data PostgreSQL. Pemulihan diuji manual. */
class Pbi23BackupTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Backup memerlukan PostgreSQL.');
        }
        Storage::fake('local');
        $this->seedPeran();
    }

    public function test_backup_menghasilkan_berkas_dump_postgresql_dan_dicatat_di_log(): void
    {
        $nama = app(BackupService::class)->buat();

        $this->assertMatchesRegularExpression('/^bloodconnect-\d{8}-\d{6}\.dump$/', $nama);
        $isi = file_get_contents(Storage::disk('local')->path('backups/' . $nama));
        $this->assertStringStartsWith('PGDMP', $isi);       // header format custom pg_dump
        $this->assertGreaterThan(1000, strlen($isi));
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'backup_dibuat']);
    }

    public function test_perintah_artisan_backup_berhasil(): void
    {
        $this->artisan('bloodconnect:backup')->expectsOutputToContain('Backup dibuat')->assertExitCode(0);
        $this->assertCount(1, app(BackupService::class)->daftar());
    }

    public function test_hanya_n_backup_terbaru_disimpan(): void
    {
        config(['bloodconnect.backup.simpan' => 2]);
        Storage::disk('local')->put('backups/bloodconnect-20250101-000001.dump', 'a');
        Storage::disk('local')->put('backups/bloodconnect-20250102-000001.dump', 'b');
        Storage::disk('local')->put('backups/bloodconnect-20250103-000001.dump', 'c');

        app(BackupService::class)->bersihkan();

        $nama = array_column(app(BackupService::class)->daftar(), 'nama');
        $this->assertSame(['bloodconnect-20250103-000001.dump', 'bloodconnect-20250102-000001.dump'], $nama);
    }

    public function test_backup_ditolak_bila_bukan_postgresql(): void
    {
        config(['database.default' => 'sqlite']);
        try {
            app(BackupService::class)->buat();
            $this->fail('Backup non-PostgreSQL seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('PostgreSQL', $e->getMessage());
        } finally {
            config(['database.default' => 'pgsql']); // pulihkan agar rollback RefreshDatabase memakai koneksi benar
        }
    }

    public function test_nama_berkas_tidak_valid_atau_traversal_ditolak(): void
    {
        $svc = app(BackupService::class);
        foreach (['../../.env', 'bloodconnect-1.dump', 'x.dump', 'bloodconnect-20250101-000001.dump'] as $n) {
            try {
                $svc->path($n);
                $this->fail("$n seharusnya ditolak");
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_restore_cli_menolak_berkas_tidak_ada_dan_tanpa_konfirmasi_tidak_menimpa(): void
    {
        $this->artisan('bloodconnect:restore', ['berkas' => 'bloodconnect-20250101-000001.dump', '--force' => true])
            ->expectsOutputToContain('tidak ditemukan')->assertExitCode(1);

        Storage::disk('local')->put('backups/bloodconnect-20250101-000001.dump', 'bukan dump asli');
        $this->artisan('bloodconnect:restore', ['berkas' => 'bloodconnect-20250101-000001.dump'])
            ->expectsConfirmation('Semua data saat ini akan DITIMPA oleh isi backup. Lanjutkan?', 'no')->assertExitCode(1);
        $this->assertCount(1, app(BackupService::class)->daftar()); // tidak ada backup pengaman = tidak sampai menimpa
    }

    public function test_restore_cli_tanpa_argumen_menampilkan_daftar(): void
    {
        $this->artisan('bloodconnect:restore')->expectsOutputToContain('Belum ada backup')->assertExitCode(0);
    }

    public function test_admin_membuat_melihat_dan_mengunduh_backup(): void
    {
        $a = $this->akun('admin_pmi');
        $this->actingAs($a)->get(route('admin.backup'))->assertOk()->assertSee('Belum ada backup');
        $this->actingAs($a)->post(route('admin.backup.store'))->assertSessionHas('success');

        $nama = app(BackupService::class)->daftar()[0]['nama'];
        $this->actingAs($a)->get(route('admin.backup'))->assertSee($nama);
        $this->actingAs($a)->get(route('admin.backup.unduh', $nama))->assertOk()->assertDownload($nama);
        $this->actingAs($a)->get(route('admin.backup.unduh', '..%2F..%2F.env'))->assertNotFound();
        $this->actingAs($a)->get(route('admin.backup.unduh', 'bloodconnect-20200101-000000.dump'))->assertNotFound();
    }

    public function test_peran_lain_tidak_boleh_mengakses_backup(): void
    {
        $this->get(route('admin.backup'))->assertRedirect();
        foreach (['petugas_rs', 'pendonor'] as $peran) {
            $u = $this->akun($peran);
            $this->actingAs($u)->get(route('admin.backup'))->assertForbidden();
            $this->actingAs($u)->post(route('admin.backup.store'))->assertForbidden();
        }
    }

    public function test_backup_dijadwalkan_harian(): void
    {
        $perintah = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->pluck('command')->implode(' ');
        $this->assertStringContainsString('bloodconnect:backup', $perintah);
    }
}
