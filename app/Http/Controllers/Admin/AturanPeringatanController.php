<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AturanPeringatan;
use App\Models\LogTransaksi;
use App\Models\RiwayatPeringatan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PBI-16: Petugas Bank Darah mengelola aturan peringatan otomatis (jenis, ambang, penerima)
 * dan melihat riwayat peringatan yang terpicu. Aturan dibaca oleh scheduler `bloodconnect:cek-peringatan`.
 */
class AturanPeringatanController extends Controller
{
    public function index()
    {
        return view('admin.aturan-peringatan', [
            'title'   => 'Aturan Peringatan',
            'aturan'  => AturanPeringatan::with('penerima')->orderBy('jenis')->orderBy('ambang')->orderBy('id')->get(),
            'petugas' => User::role('admin_pmi')->orderBy('name')->get(['id', 'name', 'email']),
            'riwayat' => RiwayatPeringatan::orderByDesc('id')->paginate(15),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'jenis'       => ['required', Rule::in(array_keys(AturanPeringatan::JENIS))],
            'ambang'      => ['required', 'integer', $this->aturanAmbang($request->input('jenis'))],
            'penerima_id' => ['nullable', 'integer', $this->aturanPenerima()],
        ], $this->pesan());

        $penerimaId = $data['penerima_id'] ?? null;
        if (AturanPeringatan::kembar($data['jenis'], (int) $data['ambang'], $penerimaId)) {
            return back()->withInput()->withErrors(['ambang' => 'Aturan dengan jenis, ambang, dan penerima yang sama sudah ada.']);
        }

        $aturan = AturanPeringatan::create([
            'jenis' => $data['jenis'], 'ambang' => (int) $data['ambang'],
            'penerima_id' => $penerimaId, 'dibuat_oleh' => $request->user()->id,
        ]);

        LogTransaksi::catat('aturan_peringatan_dibuat', 'aturan_peringatan', $aturan->id,
            "Aturan peringatan {$aturan->labelJenis()} dibuat (ambang {$aturan->ambang} {$aturan->satuan()}).",
            ['baru' => $aturan->only(['jenis', 'ambang', 'penerima_id'])]);

        return back()->with('success', "Aturan \"{$aturan->labelJenis()}\" ditambahkan.");
    }

    /** Hanya ambang yang dapat diubah; jenis dan penerima tetap (hapus lalu buat ulang bila perlu). */
    public function update(Request $request, AturanPeringatan $aturan)
    {
        $data = $request->validate([
            'ambang' => ['required', 'integer', $this->aturanAmbang($aturan->jenis)],
        ], $this->pesan());

        if (AturanPeringatan::kembar($aturan->jenis, (int) $data['ambang'], $aturan->penerima_id, $aturan->id)) {
            return back()->withInput()->withErrors(['ambang' => 'Aturan dengan jenis, ambang, dan penerima yang sama sudah ada.']);
        }

        $lama = $aturan->ambang;
        if ($lama === (int) $data['ambang']) {
            return back()->with('success', 'Tidak ada perubahan.');
        }

        $aturan->update(['ambang' => (int) $data['ambang']]);

        LogTransaksi::catat('aturan_peringatan_diubah', 'aturan_peringatan', $aturan->id,
            "Ambang aturan {$aturan->labelJenis()} diubah dari {$lama} menjadi {$aturan->ambang} {$aturan->satuan()}.",
            ['lama' => ['ambang' => $lama], 'baru' => ['ambang' => $aturan->ambang]]);

        return back()->with('success', "Ambang aturan \"{$aturan->labelJenis()}\" diubah menjadi {$aturan->ambang} {$aturan->satuan()}.");
    }

    /** Hapus aturan; riwayat peringatan yang sudah terpicu tetap tersimpan. */
    public function destroy(AturanPeringatan $aturan)
    {
        $ringkas = $aturan->only(['jenis', 'ambang', 'penerima_id']);
        $label = $aturan->labelJenis();
        $id = $aturan->id;
        $aturan->delete();

        LogTransaksi::catat('aturan_peringatan_dihapus', 'aturan_peringatan', $id,
            "Aturan peringatan {$label} (ambang {$ringkas['ambang']}) dihapus.", ['lama' => $ringkas]);

        return back()->with('success', "Aturan \"{$label}\" dihapus.");
    }

    /** Ambang harus bilangan bulat dalam rentang sesuai jenis aturan. */
    private function aturanAmbang(?string $jenis): \Closure
    {
        return function (string $atribut, mixed $nilai, \Closure $gagal) use ($jenis) {
            if (! isset(AturanPeringatan::RENTANG[$jenis])) {
                return; // jenis tidak valid sudah ditolak oleh aturan jenis
            }
            [$min, $maks] = AturanPeringatan::RENTANG[$jenis];
            if ((int) $nilai < $min || (int) $nilai > $maks) {
                $label = strtolower(AturanPeringatan::JENIS[$jenis]);
                $gagal("Ambang untuk {$label} harus antara {$min} dan {$maks} " . AturanPeringatan::SATUAN[$jenis] . '.');
            }
        };
    }

    /** Penerima kosong = semua Petugas Bank Darah; bila dipilih harus akun Petugas Bank Darah yang aktif. */
    private function aturanPenerima(): \Closure
    {
        return function (string $atribut, mixed $nilai, \Closure $gagal) {
            if ($nilai !== null && ! User::role('admin_pmi')->whereKey($nilai)->exists()) {
                $gagal('Penerima harus akun Petugas Bank Darah yang aktif.');
            }
        };
    }

    private function pesan(): array
    {
        return [
            'jenis.required'  => 'Jenis aturan wajib dipilih.',
            'jenis.in'        => 'Jenis aturan tidak valid.',
            'ambang.required' => 'Ambang wajib diisi.',
            'ambang.integer'  => 'Ambang harus berupa bilangan bulat.',
        ];
    }
}
