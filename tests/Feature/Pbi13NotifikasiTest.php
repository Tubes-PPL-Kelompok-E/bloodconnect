<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Services\NotifikasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Notifikasi dalam aplikasi. */
class Pbi13NotifikasiTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
    }

    private function notif($user, array $o = []): Notifikasi
    {
        return Notifikasi::create($o + ['user_id' => $user->id, 'jenis' => 'sistem', 'judul' => 'Judul ' . uniqid(), 'pesan' => 'Isi']);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/notifikasi')->assertRedirect();
    }

    public function test_daftar_kosong_menampilkan_pesan(): void
    {
        $this->actingAs($this->akun('pendonor'))->get('/notifikasi')->assertOk()->assertSee('Belum ada notifikasi');
    }

    public function test_notifikasi_terbaru_tampil_lebih_dulu_untuk_semua_peran(): void
    {
        foreach (['admin_pmi', 'petugas_rs', 'pendonor'] as $peran) {
            $u = $this->akun($peran);
            $this->notif($u, ['judul' => 'LAMA-' . $peran]);
            $this->notif($u, ['judul' => 'BARU-' . $peran]);
            $this->actingAs($u)->get('/notifikasi')->assertOk()->assertSeeInOrder(['BARU-' . $peran, 'LAMA-' . $peran]);
        }
    }

    public function test_filter_menurut_jenis(): void
    {
        $u = $this->akun('admin_pmi');
        $this->notif($u, ['jenis' => 'stok_kritis', 'judul' => 'JUDUL-KRITIS']);
        $this->notif($u, ['jenis' => 'panggilan', 'judul' => 'JUDUL-PANGGIL']);

        $this->actingAs($u)->get('/notifikasi?jenis=stok_kritis')->assertSee('JUDUL-KRITIS')->assertDontSee('JUDUL-PANGGIL');
        $this->actingAs($u)->get('/notifikasi?jenis=ngawur')->assertSee('JUDUL-KRITIS')->assertSee('JUDUL-PANGGIL'); // jenis tak dikenal diabaikan
    }

    public function test_lencana_menghitung_yang_belum_dibaca(): void
    {
        $u = $this->akun('pendonor');
        $this->notif($u);
        $this->notif($u);
        $this->notif($u, ['dibaca_pada' => now()]);

        $this->actingAs($u)->get('/notifikasi')->assertSee('(2 belum dibaca)', false);
    }

    public function test_membuka_notifikasi_menandai_dibaca_dan_membuka_halaman_terkait(): void
    {
        $u = $this->akun('admin_pmi');
        $n = $this->notif($u, ['url' => url('/admin/laporan')]);

        $this->actingAs($u)->get("/notifikasi/{$n->id}/baca")->assertRedirect(url('/admin/laporan'));
        $this->assertNotNull($n->fresh()->dibaca_pada);
    }

    public function test_notifikasi_tanpa_url_kembali_ke_daftar_dan_waktu_baca_tidak_berubah(): void
    {
        $u = $this->akun('admin_pmi');
        $n = $this->notif($u, ['dibaca_pada' => now()->subDay()]);
        $awal = $n->fresh()->dibaca_pada;

        $this->actingAs($u)->get("/notifikasi/{$n->id}/baca")->assertRedirect(route('notifikasi.index'));
        $this->assertEquals($awal, $n->fresh()->dibaca_pada);
    }

    public function test_tandai_semua_dibaca_hanya_milik_sendiri(): void
    {
        $a = $this->akun('pendonor');
        $b = $this->akun('pendonor');
        $this->notif($a);
        $this->notif($a);
        $punyaB = $this->notif($b);

        $this->actingAs($a)->post('/notifikasi/baca-semua')->assertSessionHas('success');
        $this->assertSame(0, Notifikasi::where('user_id', $a->id)->whereNull('dibaca_pada')->count());
        $this->assertNull($punyaB->fresh()->dibaca_pada);
    }

    public function test_pengguna_lain_tidak_bisa_membuka_notifikasi_orang(): void
    {
        $a = $this->akun('pendonor');
        $b = $this->akun('pendonor');
        $n = $this->notif($a);
        $this->actingAs($b)->get("/notifikasi/{$n->id}/baca")->assertForbidden();
        $this->assertNull($n->fresh()->dibaca_pada);
    }

    public function test_layanan_kirim_ke_banyak_penerima_dan_kunci_unik_mencegah_duplikat(): void
    {
        $a = $this->akun('admin_pmi');
        $b = $this->akun('admin_pmi');
        $svc = app(NotifikasiService::class);

        $this->assertSame(2, $svc->kirim([$a, $b], 'sistem', 'Halo', 'x'));
        $this->assertSame(2, $svc->kirim([$a, $b], 'stok_kritis', 'Kritis', 'x', null, 'kunci-1'));
        $this->assertSame(0, $svc->kirim([$a, $b], 'stok_kritis', 'Kritis', 'x', null, 'kunci-1'));
        $this->assertSame(1, Notifikasi::where('user_id', $a->id)->where('kunci_unik', 'kunci-1')->count());
    }

    public function test_jenis_peringatan_tampil_pada_halaman(): void
    {
        $u = $this->akun('admin_pmi');
        $this->notif($u, ['jenis' => 'peringatan', 'judul' => 'Suhu cold box di luar rentang']);
        $this->actingAs($u)->get('/notifikasi?jenis=peringatan')->assertSee('Suhu cold box di luar rentang');
    }
}
