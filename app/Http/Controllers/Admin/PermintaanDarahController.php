<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PermintaanDarah;
use App\Services\PermintaanDarahService;
use Illuminate\Http\Request;

/**
 * PBI-15: Petugas Bank Darah (Admin PMI) memverifikasi permintaan darah rumah sakit
 * dan melakukan alokasi kantong darah sesuai prinsip FEFO (First Expired, First Out).
 */
class PermintaanDarahController extends Controller
{
    public function __construct(private PermintaanDarahService $layanan)
    {
    }

    public function index(Request $request)
    {
        $permintaan = PermintaanDarah::query()
            ->with(['instansi', 'pemohon'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->urgensi, fn ($q, $u) => $q->where('urgensi', $u))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->whereLike('nomor_permintaan', "%{$s}%")
                ->orWhereLike('nama_rs', "%{$s}%")
                ->orWhereLike('nama_pasien', "%{$s}%")))
            ->orderByRaw("CASE WHEN status = 'menunggu' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE urgensi WHEN 'darurat' THEN 0 WHEN 'segera' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        $ringkasan = [
            'menunggu'  => PermintaanDarah::where('status', 'menunggu')->count(),
            'darurat'   => PermintaanDarah::where('status', 'menunggu')->where('urgensi', 'darurat')->count(),
            'disetujui' => PermintaanDarah::where('status', 'disetujui')->count(),
            'ditolak'   => PermintaanDarah::where('status', 'ditolak')->count(),
        ];

        return view('admin.permintaan.index', [
            'title'      => 'Permintaan Darah Rumah Sakit',
            'permintaan' => $permintaan,
            'ringkasan'  => $ringkasan,
        ]);
    }

    public function show(PermintaanDarah $permintaan)
    {
        $permintaan->load(['instansi', 'pemohon', 'pemroses', 'alokasi.kantong', 'alokasi.petugas']);
        $kandidatFefo = $permintaan->isMenunggu()
            ? $this->layanan->kandidatFefo($permintaan)
            : collect();

        return view('admin.permintaan.show', [
            'title'        => 'Verifikasi Permintaan ' . $permintaan->nomor_permintaan,
            'permintaan'   => $permintaan,
            'kandidatFefo' => $kandidatFefo,
        ]);
    }

    public function setujui(Request $request, PermintaanDarah $permintaan)
    {
        $data = $request->validate([
            'mode'          => ['nullable', 'in:otomatis,manual'],
            'kantong_ids'   => ['nullable', 'array'],
            'kantong_ids.*' => ['integer', 'exists:kantong_darah,id'],
            'catatan_pmi'   => ['nullable', 'string', 'max:1000'],
        ]);

        $kantongIds = ($data['mode'] ?? 'otomatis') === 'manual'
            ? ($data['kantong_ids'] ?? [])
            : null;

        $hasil = $this->layanan->setujuiDanAlokasikan(
            $permintaan,
            $request->user(),
            $kantongIds,
            $data['catatan_pmi'] ?? null
        );

        return redirect()
            ->route('admin.permintaan.show', $hasil)
            ->with('success', "Permintaan {$hasil->nomor_permintaan} disetujui dan {$hasil->jumlah_dialokasikan} kantong berhasil dialokasikan (FEFO).");
    }

    public function tolak(Request $request, PermintaanDarah $permintaan)
    {
        $data = $request->validate([
            'alasan_penolakan' => ['required', 'string', 'max:1000'],
            'catatan_pmi'      => ['nullable', 'string', 'max:1000'],
        ], [
            'alasan_penolakan.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $hasil = $this->layanan->tolak(
            $permintaan,
            $request->user(),
            $data['alasan_penolakan'],
            $data['catatan_pmi'] ?? null
        );

        return redirect()
            ->route('admin.permintaan.show', $hasil)
            ->with('success', "Permintaan {$hasil->nomor_permintaan} telah ditolak.");
    }
}
