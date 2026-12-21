<?php

namespace Tests\Feature;

use App\Models\BatasMinimumStok;
use App\Models\KantongDarah;
use App\Models\Notifikasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pengecekan berkala stok kritis dan kedaluwarsa tanpa notifikasi ganda. */
class SchedulerPeringatanTest extends TestCase
{
    use RefreshDatabase, Concerns;

    public function test_kantong_lewat_kedaluwarsa_diubah_statusnya_dan_dicatat(): void
    {
        $this->seedPeran();
        $this->akun('admin_pmi');
        $lewat = $this->kantong([], -1);
        $baik = $this->kantong([], 20);

        $this->artisan('bloodconnect:cek-peringatan')->assertSuccessful();

        $this->assertSame('kedaluwarsa', $lewat->fresh()->status);
        $this->assertSame('ready', $baik->fresh()->status);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'kantong_kedaluwarsa', 'entitas_id' => $lewat->id]);
    }

    public function test_notifikasi_stok_kritis_dan_fefo_alert_terkirim_sekali(): void
    {
        $this->seedPeran();
        $petugas = $this->akun('admin_pmi');
        $this->kantong(['golongan' => 'AB', 'rhesus' => 'neg'], 3);     // stok rendah sekaligus segera kedaluwarsa

        $this->artisan('bloodconnect:cek-peringatan');
        $pertama = Notifikasi::where('user_id', $petugas->id)->count();
        $this->artisan('bloodconnect:cek-peringatan');                  // dijalankan lagi -> tidak ada duplikat

        $this->assertGreaterThan(0, $pertama);
        $this->assertSame($pertama, Notifikasi::where('user_id', $petugas->id)->count());
        $this->assertTrue(Notifikasi::where('jenis', 'stok_kritis')->exists());
        $this->assertTrue(Notifikasi::where('jenis', 'kedaluwarsa')->exists());
    }

    public function test_tidak_ada_notifikasi_stok_kritis_bila_stok_cukup(): void
    {
        $this->seedPeran();
        $this->akun('admin_pmi');
        // turunkan semua batas ke 0 -> tidak ada yang kritis
        foreach (['A', 'B', 'AB', 'O'] as $g) {
            foreach (['pos', 'neg'] as $r) {
                foreach (['prc', 'wb', 'tc', 'ffp'] as $k) {
                    BatasMinimumStok::create(['golongan' => $g, 'rhesus' => $r, 'komponen' => $k, 'minimum' => 0]);
                }
            }
        }
        $this->kantong([], 30);

        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertFalse(Notifikasi::where('jenis', 'stok_kritis')->exists());
    }

    public function test_notifikasi_hanya_dilihat_pemiliknya(): void
    {
        $this->seedPeran();
        $a = $this->akun('admin_pmi');
        $b = $this->akun('admin_pmi');
        $n = Notifikasi::create(['user_id' => $a->id, 'jenis' => 'sistem', 'judul' => 'Rahasia A', 'pesan' => 'x']);

        $this->actingAs($b)->get('/notifikasi')->assertOk()->assertDontSee('Rahasia A');
        $this->get("/notifikasi/{$n->id}/baca")->assertForbidden();

        $this->actingAs($a)->get("/notifikasi/{$n->id}/baca")->assertRedirect();
        $this->assertNotNull($n->fresh()->dibaca_pada);
    }
}
