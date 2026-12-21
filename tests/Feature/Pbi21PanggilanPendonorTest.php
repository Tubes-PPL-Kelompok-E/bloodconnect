<?php

namespace Tests\Feature;

use App\Models\Donasi;
use App\Models\LogTransaksi;
use App\Models\Notifikasi;
use App\Models\PanggilanPendonor;
use App\Services\PanggilanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Respons pendonor terhadap panggilan donor. */
class Pbi21PanggilanPendonorTest extends TestCase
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

    public function test_pendonor_menjawab_bersedia_dan_petugas_diberi_tahu(): void
    {
        $petugas = $this->akun('admin_pmi');
        $akun = $this->akun('pendonor');
        $p = $this->pendonor([], $akun);
        $c = $this->panggilan($p, $petugas);

        $this->actingAs($akun)->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'bersedia'])
            ->assertRedirect("/pendonor/panggilan/{$c->id}")->assertSessionHas('success');

        $c->refresh();
        $this->assertSame('bersedia', $c->status);
        $this->assertNotNull($c->direspons_pada);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $petugas->id, 'jenis' => 'respons']);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'panggilan_direspons', 'entitas_id' => $c->id]);
    }

    public function test_pendonor_menjawab_tidak_bersedia(): void
    {
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun), $this->akun('admin_pmi'));

        $this->actingAs($akun)->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'tidak_bersedia'])->assertSessionHas('success');
        $this->assertSame('tidak_bersedia', $c->fresh()->status);
    }

    public function test_panggilan_hanya_bisa_dijawab_sekali(): void
    {
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun), $this->akun('admin_pmi'));
        $this->actingAs($akun);

        $this->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'bersedia']);
        $this->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'tidak_bersedia'])->assertSessionHasErrors('jawaban');

        $this->assertSame('bersedia', $c->fresh()->status);
        $this->assertSame(1, LogTransaksi::where('aksi', 'panggilan_direspons')->count());
    }

    public function test_jawaban_tidak_valid_ditolak(): void
    {
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun));

        $this->actingAs($akun)->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'mungkin'])->assertSessionHasErrors('jawaban');
        $this->post("/pendonor/panggilan/{$c->id}/respons", [])->assertSessionHasErrors('jawaban');
        $this->assertSame('terkirim', $c->fresh()->status);
    }

    public function test_pendonor_tidak_bisa_melihat_atau_menjawab_panggilan_milik_orang_lain(): void
    {
        $milikLain = $this->panggilan($this->pendonor());
        $this->actingAs($this->akun('pendonor'));
        $this->pendonor([], auth()->user());

        $this->get("/pendonor/panggilan/{$milikLain->id}")->assertForbidden();
        $this->post("/pendonor/panggilan/{$milikLain->id}/respons", ['jawaban' => 'bersedia'])->assertForbidden();
        $this->assertSame('terkirim', $milikLain->fresh()->status);
    }

    public function test_peran_lain_dan_tamu_ditolak(): void
    {
        $c = $this->panggilan($this->pendonor());

        $this->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'bersedia'])->assertRedirect('/login');
        $this->actingAs($this->akun('admin_pmi'))->post("/pendonor/panggilan/{$c->id}/respons", ['jawaban' => 'bersedia'])->assertForbidden();
    }

    public function test_daftar_panggilan_pendonor_hanya_milik_sendiri(): void
    {
        $akun = $this->akun('pendonor');
        $saya = $this->pendonor(['nama' => 'Saya'], $akun);
        $this->panggilan($saya, null, ['pesan' => 'Pesan untuk saya']);
        $this->panggilan($this->pendonor(), null, ['pesan' => 'Pesan orang lain']);

        $this->actingAs($akun)->get('/pendonor/panggilan')->assertOk()->assertSee('Pesan untuk saya')->assertDontSee('Pesan orang lain');
    }

    public function test_pencarian_pendonor_sesuai_golongan_rhesus_dan_kelayakan(): void
    {
        $cocok = $this->pendonor(['nama' => 'Cocok', 'golongan' => 'O', 'rhesus' => 'pos']);
        $this->pendonor(['nama' => 'BedaGolongan', 'golongan' => 'A', 'rhesus' => 'pos']);
        $this->pendonor(['nama' => 'BedaRhesus', 'golongan' => 'O', 'rhesus' => 'neg']);
        $belumLayak = $this->pendonor(['nama' => 'BelumLayak', 'golongan' => 'O', 'rhesus' => 'pos']);
        Donasi::create(['pendonor_id' => $belumLayak->id, 'tanggal_donor' => today()->subDays(10), 'volume_ml' => 350]);
        $sudahDipanggil = $this->pendonor(['nama' => 'SudahDipanggil', 'golongan' => 'O', 'rhesus' => 'pos']);
        $this->panggilan($sudahDipanggil);

        $hasil = app(PanggilanService::class)->cariPendonorSesuai('O', 'pos')->pluck('nama')->all();

        $this->assertSame(['Cocok'], $hasil);
    }

    public function test_petugas_mengirim_panggilan_dan_pendonor_menerima_notifikasi(): void
    {
        $petugas = $this->akun('admin_pmi');
        $akun = $this->akun('pendonor');
        $p = $this->pendonor(['golongan' => 'O', 'rhesus' => 'pos'], $akun);
        $this->actingAs($petugas);

        $this->post('/admin/panggilan', ['golongan' => 'O', 'rhesus' => 'pos', 'pesan' => 'Mohon donor', 'pendonor_ids' => [$p->id]])
            ->assertRedirect();

        $this->assertDatabaseHas('panggilan_pendonor', ['pendonor_id' => $p->id, 'status' => 'terkirim', 'dibuat_oleh' => $petugas->id]);
        $this->assertDatabaseHas('notifikasi', ['user_id' => $akun->id, 'jenis' => 'panggilan']);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'panggilan_dikirim']);
    }

    public function test_pendonor_tidak_sesuai_tidak_menerima_panggilan_walau_dipilih_paksa(): void
    {
        $akun = $this->akun('pendonor');
        $salah = $this->pendonor(['golongan' => 'A', 'rhesus' => 'pos'], $akun);
        $this->actingAs($this->akun('admin_pmi'));

        $this->post('/admin/panggilan', ['golongan' => 'O', 'rhesus' => 'pos', 'pesan' => 'Mohon donor', 'pendonor_ids' => [$salah->id]]);

        $this->assertSame(0, PanggilanPendonor::count());
        $this->assertSame(0, Notifikasi::count());
    }

    public function test_pesan_dan_pilihan_pendonor_wajib(): void
    {
        $this->actingAs($this->akun('admin_pmi'))
            ->post('/admin/panggilan', ['golongan' => 'O', 'rhesus' => 'pos'])
            ->assertSessionHasErrors(['pesan', 'pendonor_ids']);
    }

    /**
     * Regresi: tombol yang dinonaktifkan SEBELUM form dikirim tidak ikut terkirim, sehingga "jawaban" hilang.
     * Penonaktifan (anti klik ganda) harus ditunda dengan setTimeout dan kedua tombol wajib membawa name/value.
     */
    public function test_form_respons_membawa_nilai_tombol_dan_penonaktifan_ditunda(): void
    {
        $akun = $this->akun('pendonor');
        $c = $this->panggilan($this->pendonor([], $akun), $this->akun('admin_pmi'));

        $this->actingAs($akun)->get("/pendonor/panggilan/{$c->id}")->assertOk()
            ->assertSee('name="jawaban" value="bersedia"', false)
            ->assertSee('name="jawaban" value="tidak_bersedia"', false)
            ->assertSee('setTimeout(', false);
    }
}
