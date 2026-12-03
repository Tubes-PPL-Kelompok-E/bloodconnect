<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Instansi;
use App\Models\PanggilanPendonor;
use App\Services\PanggilanService;
use App\Services\PendaftaranDitolak;
use Illuminate\Http\Request;

/** Panggil pendonor: cari pendonor yang sesuai, kirim panggilan, pantau rekap respons. */
class PanggilanController extends Controller
{
    public function __construct(private PanggilanService $panggilan)
    {
    }

    public function index(Request $request)
    {
        $golongan = in_array($request->query('golongan'), ['A', 'B', 'AB', 'O'], true) ? $request->query('golongan') : null;
        $rhesus = in_array($request->query('rhesus'), ['pos', 'neg'], true) ? $request->query('rhesus') : null;
        $kota = $request->has('kota') ? $request->query('kota') : Instansi::where('tipe', 'pmi')->orderBy('id')->value('kota');
        $status = in_array($request->query('status'), array_keys(PanggilanPendonor::STATUS), true) ? $request->query('status') : null;

        $kandidat = ($golongan && $rhesus)
            ? $this->panggilan->cariPendonorSesuai($golongan, $rhesus, $kota ?: null)
            : collect();

        return view('admin.panggilan', [
            'title'    => 'Panggil Pendonor',
            'golongan' => $golongan,
            'rhesus'   => $rhesus,
            'kota'     => $kota,
            'kandidat' => $kandidat,
                        'rekap'    => PanggilanPendonor::with(['pendonor', 'pengirim'])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->orderByDesc('dikirim_pada')->orderByDesc('id')->paginate(10)->withQueryString(),
            'status'   => $status,
            'hitung'   => PanggilanPendonor::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'golongan'       => ['required', 'in:A,B,AB,O'],
            'rhesus'         => ['required', 'in:pos,neg'],
            'pesan'          => ['required', 'string', 'max:500'],
            'pendonor_ids'   => ['required', 'array', 'min:1'],
            'pendonor_ids.*' => ['integer'],
        ], [
            'pendonor_ids.required' => 'Pilih minimal satu pendonor.',
            'pesan.required'        => 'Pesan panggilan wajib diisi.',
        ]);

        $terkirim = $this->panggilan->kirim($data['pendonor_ids'], $data['golongan'], $data['rhesus'], $data['pesan'], $request->user());

        $redirect = redirect()->route('admin.panggilan', ['golongan' => $data['golongan'], 'rhesus' => $data['rhesus'], 'kota' => $request->input('kota')]);

        return $terkirim
            ? $redirect->with('success', "{$terkirim} panggilan terkirim sebagai notifikasi dalam aplikasi.")
            : $redirect->withErrors(['panggilan' => 'Tidak ada panggilan terkirim: pendonor yang dipilih tidak sesuai, belum layak, atau sudah dipanggil.']);
    }
    
    /** Tarik panggilan yang belum dijawab pendonor. */
    public function tarik(Request $request, PanggilanPendonor $panggilan)
    {
        try {
            $this->panggilan->tarik($panggilan, $request->user());
        } catch (PendaftaranDitolak $e) {
            return back()->withErrors(['panggilan' => $e->getMessage()]);
        }

        return back()->with('success', 'Panggilan ditarik. Pendonor diberi tahu.');
    }

    
    /** Ubah pesan panggilan yang belum dijawab pendonor. */
    public function update(Request $request, PanggilanPendonor $panggilan)
    {
        $data = $request->validate(
            ['pesan' => ['required', 'string', 'max:500']],
            ['pesan.required' => 'Pesan panggilan wajib diisi.']
        );

        try {
            $this->panggilan->ubahPesan($panggilan, $data['pesan'], $request->user());
        } catch (PendaftaranDitolak $e) {
            return back()->withErrors(['panggilan' => $e->getMessage()]);
        }

        return back()->with('success', 'Pesan panggilan diubah. Pendonor diberi tahu.');
    }

}
