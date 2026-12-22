<?php

namespace App\Http\Controllers;

use App\Models\PermintaanDarah;
use App\Services\StokService;
use Illuminate\Http\Request;

/**
 * Dashboard stok darah. Halaman dimuat sekali, lalu data diperbarui otomatis
 * tiap 30 detik lewat endpoint JSON (polling).
 */
class DashboardController extends Controller
{
    public function __construct(private StokService $stok)
    {
    }

    /** Dashboard Petugas Bank Darah (UTD PMI): kartu ringkasan, grafik stok, FEFO Alert. */
    public function admin(Request $request)
    {
        $data = $this->stok->dashboard($request->query('komponen'));

        return view('admin.dashboard', [
            'title'   => 'Dashboard Admin UTD PMI',
            'data'    => $data,
            'pending' => $data['ringkasan']['permintaan_pending'],
        ]);
    }

    /** Dashboard Admin RS: ringkasan baca-saja; permintaan hanya milik RS-nya sendiri. */
    public function rs(Request $request)
    {
        $rs = $request->user()->instansiRs();
        $milikRs = fn () => PermintaanDarah::where('instansi_id', $rs?->id ?? 0);

        $bulanIni = $milikRs()->whereBetween('diajukan_pada', [now()->startOfMonth(), now()->endOfMonth()]);
        $hitung = [
            'bulan_ini' => (clone $bulanIni)->count(),
            'diproses'  => $milikRs()->where('status', 'menunggu')->count(),
            'dikirim'   => $milikRs()->where('status', 'dalam_perjalanan')->count(),
            'selesai'   => (clone $bulanIni)->where('status', 'diterima')->count(),
        ];

        // Katalog stok PMI per golongan (semua rhesus)
        $perKombinasi = $this->stok->stokSiapPerKombinasi();
        $katalog = [];
        foreach (['A', 'B', 'AB', 'O'] as $g) {
            $prc = ($perKombinasi["$g|pos|prc"] ?? 0) + ($perKombinasi["$g|neg|prc"] ?? 0);
            $wb = ($perKombinasi["$g|pos|wb"] ?? 0) + ($perKombinasi["$g|neg|wb"] ?? 0);
            $total = $perKombinasi->filter(fn ($v, $k) => str_starts_with($k, "$g|"))->sum();
            $katalog[] = ['golongan' => $g, 'prc' => $prc, 'wb' => $wb, 'total' => $total,
                'status' => $total === 0 ? 'Kosong' : ($total < 10 ? 'Terbatas' : 'Tersedia')];
        }

        return view('rs.dashboard', [
            'title'      => 'Dashboard Rumah Sakit',
            'data'       => $this->stok->dashboard(null, $rs, true),
            'rs'         => $rs,
            'permintaan' => $milikRs()->with('instansi')
                ->orderByRaw("CASE WHEN prioritas = 'cito' THEN 0 ELSE 1 END")->orderByDesc('diajukan_pada')->limit(5)->get(),
            'hitung'     => $hitung,
            'katalog'    => $katalog,
        ]);
    }

    /** Endpoint polling 30 detik. Admin RS hanya mendapat hitungan permintaan miliknya. */
    public function data(Request $request)
    {
        $user = $request->user();
        $isRs = $user->hasRole('petugas_rs');

        return response()->json($this->stok->dashboard(
            $request->query('komponen'),
            $isRs ? $user->instansiRs() : null,
            $isRs
        ));
    }
}
