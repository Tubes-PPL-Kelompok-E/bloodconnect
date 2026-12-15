<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermintaanDarahRequest;
use App\Models\PermintaanDarah;
use App\Models\User;
use App\Services\PermintaanDarahService;
use App\Services\StokService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * PBI-15: Petugas Rumah Sakit mengajukan dan memantau permintaan darah ke UTD PMI.
 */
class PermintaanDarahController extends Controller
{
    public function __construct(private PermintaanDarahService $layanan)
    {
    }

    private function queryMilikRs(User $user): Builder
    {
        $rs = $user->instansiRs();

        return PermintaanDarah::query()->where(function (Builder $q) use ($user, $rs) {
            if ($rs) {
                $q->where('instansi_id', $rs->id)->orWhere('pemohon_id', $user->id);
            } else {
                $q->where('pemohon_id', $user->id);
            }
        });
    }

    private function pastikanMilikRs(User $user, PermintaanDarah $permintaan): void
    {
        $rs = $user->instansiRs();
        $milik = $permintaan->pemohon_id === $user->id
            || ($rs !== null && $permintaan->instansi_id === $rs->id);

        abort_unless($milik, 403, 'Anda tidak berhak mengakses permintaan darah instansi lain.');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $dasar = $this->queryMilikRs($user);

        $permintaan = (clone $dasar)
            ->withCount('alokasi')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->urgensi, fn ($q, $u) => $q->where('urgensi', $u))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('nomor_permintaan', "%{$s}%")
                ->orWhereLike('nama_pasien', "%{$s}%")))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $ringkasan = [
            'menunggu'  => (clone $dasar)->where('status', 'menunggu')->count(),
            'disetujui' => (clone $dasar)->where('status', 'disetujui')->count(),
            'ditolak'   => (clone $dasar)->where('status', 'ditolak')->count(),
        ];

        return view('rs.permintaan.index', [
            'title'      => 'Permintaan Darah RS',
            'rs'         => $user->instansiRs(),
            'permintaan' => $permintaan,
            'ringkasan'  => $ringkasan,
        ]);
    }

    public function create(Request $request, StokService $stok)
    {
        return view('rs.permintaan.create', [
            'title'         => 'Ajukan Permintaan Darah',
            'rs'            => $request->user()->instansiRs(),
            'stokKombinasi' => $stok->stokSiapPerKombinasi(),
        ]);
    }

    public function store(StorePermintaanDarahRequest $request)
    {
        $permintaan = $this->layanan->buat($request->user(), $request->validated());

        return redirect()
            ->route('petugas.permintaan.show', $permintaan)
            ->with('success', "Permintaan darah {$permintaan->nomor_permintaan} berhasil diajukan ke UTD PMI.");
    }

    public function show(Request $request, PermintaanDarah $permintaan)
    {
        $this->pastikanMilikRs($request->user(), $permintaan);
        $permintaan->load(['alokasi.kantong', 'pemohon', 'pemroses']);

        return view('rs.permintaan.show', [
            'title'      => 'Detail Permintaan ' . $permintaan->nomor_permintaan,
            'permintaan' => $permintaan,
        ]);
    }

    public function batal(Request $request, PermintaanDarah $permintaan)
    {
        $this->pastikanMilikRs($request->user(), $permintaan);
        $this->layanan->batalkanOlehRs($permintaan, $request->user());

        return redirect()
            ->route('petugas.permintaan.show', $permintaan)
            ->with('success', "Permintaan {$permintaan->nomor_permintaan} berhasil dibatalkan.");
    }
}
