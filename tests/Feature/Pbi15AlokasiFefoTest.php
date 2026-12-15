<?php

namespace Tests\Feature;

use App\Models\Instansi;
use App\Models\DetailAlokasiDarah;
use App\Models\KantongDarah;
use App\Models\LogTransaksi;
use App\Models\Notifikasi;
use App\Models\PermintaanDarah;
use App\Models\User;
use App\Services\AlokasiFefoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Pbi15AlokasiFefoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Instansi $rs;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin_pmi', 'web');
        Role::findOrCreate('petugas_rs', 'web');
        $this->admin = User::create(['name' => 'Petugas PMI', 'email' => 'pmi@example.test', 'password' => 'password']);
        $this->admin->assignRole('admin_pmi');
        $this->rs = Instansi::create(['kode' => 'RS-001', 'nama' => 'RS Contoh', 'tipe' => 'rumah_sakit', 'alamat' => 'Jalan Contoh', 'kota' => 'Bandung']);
        $rsUser = User::create(['name' => 'Petugas RS', 'email' => 'rs@example.test', 'instansi' => 'RS Contoh', 'password' => 'password']);
        $rsUser->assignRole('petugas_rs');
    }

    private function kantong(string $kode, string $expiry, int $volume = 250): KantongDarah
    {
        return KantongDarah::create([
            'kode_batch' => $kode, 'tanggal_donor' => today()->subDays(2), 'volume_ml' => $volume,
            'komponen' => 'prc', 'golongan' => 'A', 'rhesus' => 'pos', 'tanggal_kedaluwarsa' => $expiry,
            'status' => 'ready',
        ]);
    }

    private function permintaan(int $volume = 500): PermintaanDarah
    {
        return PermintaanDarah::create([
            'instansi_id' => $this->rs->id, 'dibuat_oleh' => User::where('email', 'rs@example.test')->value('id'),
            'golongan' => 'A', 'rhesus' => 'pos', 'komponen' => 'prc', 'volume_diminta' => $volume, 'status' => 'menunggu',
        ]);
    }

    public function test_fefo_reserves_earliest_expiry_and_notifies_hospital(): void
    {
        $late = $this->kantong('BATCH-LATE', today()->addDays(20)->toDateString());
        $early = $this->kantong('BATCH-EARLY', today()->addDays(5)->toDateString());
        $p = $this->permintaan(250);

        app(AlokasiFefoService::class)->setujui($p, $this->admin);

        $this->assertDatabaseHas('detail_alokasi_darah', ['permintaan_id' => $p->id, 'kantong_id' => $early->id]);
        $this->assertDatabaseHas('kantong_darah', ['id' => $early->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('kantong_darah', ['id' => $late->id, 'status' => 'ready']);
        $this->assertDatabaseHas('permintaan_darah', ['id' => $p->id, 'status' => 'disetujui', 'volume_dialokasikan' => 250]);
        $this->assertDatabaseHas('notifikasi', ['user_id' => User::where('email', 'rs@example.test')->value('id'), 'jenis' => 'respons']);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_disetujui', 'entitas_id' => $p->id]);
    }

    public function test_partial_allocation_when_stock_is_insufficient(): void
    {
        $this->kantong('BATCH-ONLY', today()->addDays(8)->toDateString(), 250);
        $p = $this->permintaan(500);
        app(AlokasiFefoService::class)->setujui($p, $this->admin);
        $this->assertDatabaseHas('permintaan_darah', ['id' => $p->id, 'status' => 'disetujui', 'volume_dialokasikan' => 250]);
        $this->assertSame(1, $p->fresh()->detailAlokasi()->count());
    }

    public function test_one_blood_bag_cannot_be_allocated_twice(): void
    {
        $bag = $this->kantong('BATCH-UNIQUE', today()->addDays(9)->toDateString());
        $first = $this->permintaan(250);
        $second = $this->permintaan(250);
        $service = app(AlokasiFefoService::class);
        $service->setujui($first, $this->admin);
        $service->setujui($second, $this->admin);
        $this->assertSame(1, DetailAlokasiDarah::where('kantong_id', $bag->id)->count());
        $this->assertDatabaseCount('detail_alokasi_darah', 1);
        $this->assertSame(0, $second->fresh()->volume_dialokasikan);
    }

    public function test_releasing_allocation_returns_bag_to_ready_and_deletes_detail(): void
    {
        $bag = $this->kantong('BATCH-RELEASE', today()->addDays(12)->toDateString());
        $p = $this->permintaan(250);
        $service = app(AlokasiFefoService::class);
        $service->setujui($p, $this->admin);
        $service->lepaskan($p, null, $this->admin);
        $this->assertDatabaseHas('kantong_darah', ['id' => $bag->id, 'status' => 'ready']);
        $this->assertDatabaseMissing('detail_alokasi_darah', ['permintaan_id' => $p->id]);
        $this->assertDatabaseHas('permintaan_darah', ['id' => $p->id, 'status' => 'menunggu', 'volume_dialokasikan' => 0]);
    }

    public function test_replacing_allocation_returns_old_bag_to_ready_and_reserves_new_bag(): void
    {
        $old = $this->kantong('BATCH-OLD', today()->addDays(6)->toDateString());
        $new = $this->kantong('BATCH-NEW', today()->addDays(15)->toDateString());
        $p = $this->permintaan(250);
        $service = app(AlokasiFefoService::class);
        $service->setujui($p, $this->admin);
        $detail = $p->fresh()->detailAlokasi()->firstOrFail();
        $service->gantiKantong($p, $detail, $new->id, $this->admin);
        $this->assertDatabaseHas('kantong_darah', ['id' => $old->id, 'status' => 'ready']);
        $this->assertDatabaseHas('kantong_darah', ['id' => $new->id, 'status' => 'reserved']);
        $this->assertDatabaseHas('detail_alokasi_darah', ['id' => $detail->id, 'kantong_id' => $new->id]);
    }

    public function test_rejection_requires_reason_at_http_layer_and_logs_it(): void
    {
        $p = $this->permintaan(250);
        $this->actingAs($this->admin)->post(route('admin.permintaan.tolak', $p), ['alasan_penolakan' => ''])->assertSessionHasErrors('alasan_penolakan');
        app(AlokasiFefoService::class)->tolak($p, $this->admin, 'Stok tidak tersedia');
        $this->assertDatabaseHas('permintaan_darah', ['id' => $p->id, 'status' => 'ditolak', 'alasan_penolakan' => 'Stok tidak tersedia']);
        $this->assertDatabaseHas('log_transaksi', ['aksi' => 'permintaan_ditolak', 'entitas_id' => $p->id]);
    }
}
