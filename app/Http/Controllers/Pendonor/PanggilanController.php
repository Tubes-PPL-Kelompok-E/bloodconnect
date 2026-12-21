<?php

namespace App\Http\Controllers\Pendonor;

use App\Http\Controllers\Controller;
use App\Models\Instansi;
use App\Models\PanggilanPendonor;
use App\Services\PanggilanService;
use App\Services\PendaftaranDitolak;
use Illuminate\Http\Request;

/** Pendonor menjawab panggilan donor (bersedia / tidak bersedia). */
class PanggilanController extends Controller
{
    use Concerns;

    public function index(Request $request)
    {
        $pendonor = $this->pendonorSaya($request);
        if (! $pendonor) {
            return $this->belumTerhubung();
        }

        return view('pendonor.panggilan-index', ['title' => 'Panggilan Donor', 'panggilan' => $pendonor->panggilan()->paginate(10)]);
    }

    public function show(Request $request, PanggilanPendonor $panggilan)
    {
        $pendonor = $this->pendonorSaya($request);
        if (! $pendonor) {
            return $this->belumTerhubung();
        }
        abort_unless($panggilan->pendonor_id === $pendonor->id, 403, 'Panggilan ini bukan milik Anda.');

        return view('pendonor.panggilan-show', [
            'title'     => 'Panggilan Donor',
            'panggilan' => $panggilan->load('pengirim'),
            'utd'       => Instansi::where('tipe', 'pmi')->orderBy('id')->first(),
        ]);
    }

    public function respons(Request $request, PanggilanPendonor $panggilan, PanggilanService $layanan)
    {
        $pendonor = $this->pendonorSaya($request);
        if (! $pendonor) {
            return $this->belumTerhubung();
        }
        abort_unless($panggilan->pendonor_id === $pendonor->id, 403, 'Panggilan ini bukan milik Anda.');

        $data = $request->validate(
            ['jawaban' => ['required', 'in:bersedia,tidak_bersedia']],
            ['jawaban.required' => 'Pilih Bersedia atau Tidak Bersedia.', 'jawaban.in' => 'Pilihan jawaban tidak valid.']
        );

        try {
            $layanan->respons($panggilan, $pendonor, $data['jawaban']);
        } catch (PendaftaranDitolak $e) {
            return redirect()->route('pendonor.panggilan.show', $panggilan)->withErrors(['jawaban' => $e->getMessage()]);
        }

        return redirect()->route('pendonor.panggilan.show', $panggilan)->with('success',
            $data['jawaban'] === 'bersedia'
                ? 'Terima kasih! Jawaban "Bersedia" sudah dikirim ke UTD PMI. Petugas akan menghubungi Anda.'
                : 'Jawaban "Tidak Bersedia" sudah dikirim. Terima kasih sudah merespons.');
    }
}
