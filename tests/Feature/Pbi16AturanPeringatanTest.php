<?php

namespace Tests\Feature;

use App\Models\AturanPeringatan;
use App\Models\BatasMinimumStok;
use App\Models\Notifikasi;
use App\Models\RiwayatPeringatan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** PBI-16: aturan peringatan otomatis (penyimpanan, daftar dan riwayat, ubah ambang, hapus, scheduler). */
class Pbi16AturanPeringatanTest extends TestCase
{
    use Concerns, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPeran();
    }

    private function aturan(string $jenis, int $ambang, ?int $penerimaId = null): AturanPeringatan
    {
        return AturanPeringatan::create(['jenis' => $jenis, 'ambang' => $ambang, 'penerima_id' => $penerimaId]);
    }

    /** Hapus aturan bawaan migrasi agar tiap tes hanya memakai aturan yang dibuatnya sendiri. */
    private function kosongkanAturan(): void
    {
        AturanPeringatan::query()->delete();
    }

    /** Semua batas minimum 0, kecuali A positif PRC = $minimum (jumlah batas A+ = $minimum). */
    private function hanyaBatasAPositif(int $minimum): void
    {
        foreach (BatasMinimumStok::GOLONGAN as $g) {
            foreach (array_keys(BatasMinimumStok::RHESUS) as $r) {
                foreach (BatasMinimumStok::KOMPONEN as $k) {
                    $nilai = ($g === 'A' && $r === 'pos' && $k === 'prc') ? $minimum : 0;
                    BatasMinimumStok::create(['golongan' => $g, 'rhesus' => $r, 'komponen' => $k, 'minimum' => $nilai]);
                }
            }
        }
    }

    // ---------------------------------------------------------------- penyimpanan aturan

    public function test_aturan_bawaan_dibuat_oleh_migrasi(): void
    {
        $this->assertDatabaseHas('aturan_peringatan', ['jenis' => 'stok_kritis', 'ambang' => 100, 'penerima_id' => null]);
        $this->assertDatabaseHas('aturan_peringatan', ['jenis' => 'kedaluwarsa', 'ambang' => 7, 'penerima_id' => null]);
    }

    public function test_tambah_aturan_tersimpan_dan_tercatat_di_log(): void
    {
        $admin = $this->akun('admin_pmi');

        $this->actingAs($admin)->post(route('admin.aturan-peringatan.store'), [
            'jenis' => 'kedaluwarsa', 'ambang' => 3, 'penerima_id' => $admin->id,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('aturan_peringatan', [
            'jenis' => 'kedaluwarsa', 'ambang' => 3, 'penerima_id' => $admin->id, 'dibuat_oleh' => $admin->id,
        ]);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'aturan_peringatan_dibuat', 'user_id' => $admin->id]);
    }

    public static function batasAmbang(): array
    {
        return [
            'kedaluwarsa 0 ditolak'     => ['kedaluwarsa', 0, false],
            'kedaluwarsa 1 diterima'    => ['kedaluwarsa', 1, true],
            'kedaluwarsa 365 diterima'  => ['kedaluwarsa', 365, true],
            'kedaluwarsa 366 ditolak'   => ['kedaluwarsa', 366, false],
            'stok kritis 0 ditolak'     => ['stok_kritis', 0, false],
            'stok kritis 1 diterima'    => ['stok_kritis', 1, true],
            'stok kritis 500 diterima'  => ['stok_kritis', 500, true],
            'stok kritis 501 ditolak'   => ['stok_kritis', 501, false],
        ];
    }

    #[DataProvider('batasAmbang')]
    public function test_ambang_harus_dalam_rentang_sesuai_jenis(string $jenis, int $ambang, bool $diterima): void
    {
        $admin = $this->akun('admin_pmi');
        $sebelum = AturanPeringatan::count();

        $respons = $this->actingAs($admin)->post(route('admin.aturan-peringatan.store'), ['jenis' => $jenis, 'ambang' => $ambang]);

        if ($diterima) {
            $respons->assertSessionHasNoErrors();
            $this->assertSame($sebelum + 1, AturanPeringatan::count());
        } else {
            $respons->assertSessionHasErrors('ambang');
            $this->assertSame($sebelum, AturanPeringatan::count());
        }
    }

    public function test_ambang_bukan_angka_dan_jenis_tidak_valid_ditolak(): void
    {
        $admin = $this->akun('admin_pmi');

        $this->actingAs($admin)->post(route('admin.aturan-peringatan.store'), ['jenis' => 'kedaluwarsa', 'ambang' => 'abc'])
            ->assertSessionHasErrors('ambang');
        $this->post(route('admin.aturan-peringatan.store'), ['jenis' => 'aneh', 'ambang' => 5])
            ->assertSessionHasErrors('jenis');
    }

    public function test_aturan_kembar_ditolak(): void
    {
        $admin = $this->akun('admin_pmi');

        // sama dengan aturan bawaan: kedaluwarsa, ambang 7, semua petugas
        $this->actingAs($admin)->post(route('admin.aturan-peringatan.store'), ['jenis' => 'kedaluwarsa', 'ambang' => 7])
            ->assertSessionHasErrors('ambang');
        $this->assertSame(1, AturanPeringatan::where('jenis', 'kedaluwarsa')->where('ambang', 7)->count());

        // ambang sama tetapi penerima berbeda boleh
        $this->post(route('admin.aturan-peringatan.store'), ['jenis' => 'kedaluwarsa', 'ambang' => 7, 'penerima_id' => $admin->id])
            ->assertSessionHasNoErrors();
    }

    public function test_penerima_harus_petugas_bank_darah(): void
    {
        $admin = $this->akun('admin_pmi');
        $pendonor = $this->akun('pendonor');

        $this->actingAs($admin)->post(route('admin.aturan-peringatan.store'), [
            'jenis' => 'kedaluwarsa', 'ambang' => 4, 'penerima_id' => $pendonor->id,
        ])->assertSessionHasErrors('penerima_id');

        $this->assertDatabaseMissing('aturan_peringatan', ['ambang' => 4]);
    }

    // ---------------------------------------------------------------- daftar aturan dan riwayat

    public function test_halaman_menampilkan_aturan_dan_riwayat(): void
    {
        $admin = $this->akun('admin_pmi');
        $a = $this->aturan('kedaluwarsa', 9);
        RiwayatPeringatan::catat($a, 'uji:1', 'Segera kedaluwarsa: B-UJI-1', 'Pesan peringatan uji', 2);

        $this->actingAs($admin)->get(route('admin.aturan-peringatan'))
            ->assertOk()
            ->assertSee('Aturan Peringatan Otomatis')
            ->assertSee('Kantong hampir kedaluwarsa')
            ->assertSee('Riwayat Peringatan Terpicu')
            ->assertSee('Segera kedaluwarsa: B-UJI-1')
            ->assertSee('Pesan peringatan uji');
    }

    public function test_riwayat_kosong_menampilkan_pesan(): void
    {
        $this->actingAs($this->akun('admin_pmi'))->get(route('admin.aturan-peringatan'))
            ->assertOk()->assertSee('Belum ada peringatan yang terpicu.');
    }

    // ---------------------------------------------------------------- ubah ambang

    public function test_ubah_ambang_tersimpan_dan_tercatat_lama_baru(): void
    {
        $admin = $this->akun('admin_pmi');
        $a = $this->aturan('kedaluwarsa', 9);

        $this->actingAs($admin)->put(route('admin.aturan-peringatan.update', $a), ['ambang' => 12])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(12, $a->fresh()->ambang);
        $log = \App\Models\LogTransaksi::where('aksi', 'aturan_peringatan_diubah')->firstOrFail();
        $this->assertSame(9, $log->nilai_lama['ambang']);
        $this->assertSame(12, $log->nilai_baru['ambang']);
    }

    public function test_ubah_ambang_di_luar_rentang_atau_kembar_ditolak(): void
    {
        $admin = $this->akun('admin_pmi');
        $a = $this->aturan('kedaluwarsa', 9);

        $this->actingAs($admin)->put(route('admin.aturan-peringatan.update', $a), ['ambang' => 366])->assertSessionHasErrors('ambang');
        $this->put(route('admin.aturan-peringatan.update', $a), ['ambang' => 7])->assertSessionHasErrors('ambang'); // kembar aturan bawaan
        $this->assertSame(9, $a->fresh()->ambang);
    }

    public function test_ubah_ambang_hanya_mengubah_ambang(): void
    {
        $admin = $this->akun('admin_pmi');
        $a = $this->aturan('stok_kritis', 80, $admin->id);

        $this->actingAs($admin)->put(route('admin.aturan-peringatan.update', $a), [
            'ambang' => 120, 'jenis' => 'kedaluwarsa', 'penerima_id' => null,
        ]);

        $a->refresh();
        $this->assertSame(120, $a->ambang);
        $this->assertSame('stok_kritis', $a->jenis);
        $this->assertSame($admin->id, $a->penerima_id);
    }

    // ---------------------------------------------------------------- hapus aturan

    public function test_hapus_aturan_menyisakan_riwayatnya(): void
    {
        $admin = $this->akun('admin_pmi');
        $a = $this->aturan('kedaluwarsa', 9);
        $riwayat = RiwayatPeringatan::catat($a, 'uji:hapus', 'Judul', 'Pesan', 1);

        $this->actingAs($admin)->delete(route('admin.aturan-peringatan.destroy', $a))
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseMissing('aturan_peringatan', ['id' => $a->id]);
        $this->assertNull($riwayat->fresh()->aturan_id);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'aturan_peringatan_dihapus', 'entitas_id' => $a->id]);
    }

    // ---------------------------------------------------------------- hak akses

    public function test_hanya_petugas_bank_darah_boleh_mengelola_aturan(): void
    {
        $a = $this->aturan('kedaluwarsa', 9);

        foreach (['petugas_rs', 'pendonor'] as $peran) {
            $this->actingAs($this->akun($peran));
            $this->get(route('admin.aturan-peringatan'))->assertForbidden();
            $this->post(route('admin.aturan-peringatan.store'), ['jenis' => 'kedaluwarsa', 'ambang' => 4])->assertForbidden();
            $this->put(route('admin.aturan-peringatan.update', $a), ['ambang' => 4])->assertForbidden();
            $this->delete(route('admin.aturan-peringatan.destroy', $a))->assertForbidden();
        }

        $this->assertSame(9, $a->fresh()->ambang);
        $this->assertSame(0, AturanPeringatan::where('ambang', 4)->count());
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('admin.aturan-peringatan'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------- scheduler

    public function test_ambang_stok_kritis_mengikuti_aturan(): void
    {
        $petugas = $this->akun('admin_pmi');
        $this->hanyaBatasAPositif(10);
        foreach (range(1, 6) as $i) {
            $this->kantong(['golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc'], 30);   // stok A+ = 6 dari batas 10
        }
        $this->kosongkanAturan();

        // 6 x 100 = 600 tidak di bawah 10 x 50 = 500 -> belum kritis
        $a = $this->aturan('stok_kritis', 50);
        $this->artisan('bloodconnect:cek-peringatan')->assertSuccessful();
        $this->assertSame(0, Notifikasi::where('jenis', 'stok_kritis')->count());

        // naikkan ambang ke 100% -> 600 < 1000 -> kritis
        $a->update(['ambang' => 100]);
        $this->artisan('bloodconnect:cek-peringatan');
        $this->assertSame(1, Notifikasi::where('jenis', 'stok_kritis')->where('user_id', $petugas->id)->count());
        $this->assertStringContainsString('A (+)', Notifikasi::where('jenis', 'stok_kritis')->first()->judul);
    }

    public function test_stok_tepat_di_ambang_belum_dianggap_kritis(): void
    {
        $this->akun('admin_pmi');
        $this->hanyaBatasAPositif(10);
        foreach (range(1, 5) as $i) {
            $this->kantong(['golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc'], 30);   // 5 dari 10
        }
        $this->kosongkanAturan();
        $this->aturan('stok_kritis', 50);                                                       // 5 tepat sama dengan 50% dari 10

        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame(0, Notifikasi::where('jenis', 'stok_kritis')->count());
    }

    public function test_ambang_kedaluwarsa_mengikuti_aturan(): void
    {
        $petugas = $this->akun('admin_pmi');
        $this->kantong([], 5);
        $this->kosongkanAturan();

        $a = $this->aturan('kedaluwarsa', 5);                    // sisa 5 hari tidak kurang dari 5 -> belum
        $this->artisan('bloodconnect:cek-peringatan');
        $this->assertSame(0, Notifikasi::where('jenis', 'kedaluwarsa')->count());

        $a->update(['ambang' => 6]);                             // sisa 5 hari kurang dari 6 -> peringatan
        $this->artisan('bloodconnect:cek-peringatan');
        $this->assertSame(1, Notifikasi::where('jenis', 'kedaluwarsa')->where('user_id', $petugas->id)->count());
    }

    public function test_peringatan_tidak_terkirim_dua_kali_dan_riwayat_tidak_ganda(): void
    {
        $petugas = $this->akun('admin_pmi');
        $this->kantong([], 3);
        $this->kantong(['golongan' => 'AB', 'rhesus' => 'neg'], 3);

        $this->artisan('bloodconnect:cek-peringatan');
        $notif = Notifikasi::where('user_id', $petugas->id)->count();
        $riwayat = RiwayatPeringatan::count();
        $this->assertGreaterThan(0, $notif);
        $this->assertSame($notif, $riwayat);                     // satu penerima: satu notifikasi = satu baris riwayat

        $this->artisan('bloodconnect:cek-peringatan');
        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame($notif, Notifikasi::where('user_id', $petugas->id)->count());
        $this->assertSame($riwayat, RiwayatPeringatan::count());
    }

    public function test_riwayat_mencatat_jenis_ambang_dan_jumlah_penerima(): void
    {
        $this->akun('admin_pmi');
        $this->akun('admin_pmi');
        $kantong = $this->kantong([], 2);
        $this->kosongkanAturan();
        $a = $this->aturan('kedaluwarsa', 7);

        $this->artisan('bloodconnect:cek-peringatan');

        $r = RiwayatPeringatan::firstOrFail();
        $this->assertSame($a->id, $r->aturan_id);
        $this->assertSame('kedaluwarsa', $r->jenis);
        $this->assertSame(7, $r->ambang);
        $this->assertSame(2, $r->jumlah_penerima);
        $this->assertStringContainsString($kantong->kode_batch, $r->judul);
    }

    public function test_aturan_yang_dihapus_tidak_lagi_memicu_peringatan(): void
    {
        $this->akun('admin_pmi');
        $this->kantong([], 2);
        $this->kosongkanAturan();

        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame(0, Notifikasi::count());
        $this->assertSame(0, RiwayatPeringatan::count());
    }

    public function test_hanya_penerima_aturan_yang_diberi_tahu(): void
    {
        $a = $this->akun('admin_pmi');
        $b = $this->akun('admin_pmi');
        $this->kantong([], 2);
        $this->kosongkanAturan();
        $this->aturan('kedaluwarsa', 7, $a->id);

        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame(1, Notifikasi::where('user_id', $a->id)->where('jenis', 'kedaluwarsa')->count());
        $this->assertSame(0, Notifikasi::where('user_id', $b->id)->count());
        $this->assertSame(1, RiwayatPeringatan::firstOrFail()->jumlah_penerima);
    }

    public function test_penerima_nonaktif_tidak_menerima_peringatan(): void
    {
        $a = $this->akun('admin_pmi');
        $this->kantong([], 2);
        $this->kosongkanAturan();
        $this->aturan('kedaluwarsa', 7, $a->id);
        $a->delete();                                            // akun dinonaktifkan (soft delete)

        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame(0, Notifikasi::count());
        $this->assertSame(0, RiwayatPeringatan::count());
    }

    public function test_petugas_baru_tetap_diberi_tahu_tanpa_riwayat_ganda(): void
    {
        $this->akun('admin_pmi');
        $this->kantong([], 2);
        $this->kosongkanAturan();
        $this->aturan('kedaluwarsa', 7);

        $this->artisan('bloodconnect:cek-peringatan');
        $baru = $this->akun('admin_pmi');
        $this->artisan('bloodconnect:cek-peringatan');

        $this->assertSame(1, Notifikasi::where('user_id', $baru->id)->count());
        $this->assertSame(1, RiwayatPeringatan::count());
    }
}
