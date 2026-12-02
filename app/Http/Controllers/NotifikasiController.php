<?php

namespace App\Http\Controllers;

use App\Models\Notifikasi;
use Illuminate\Http\Request;

/** Daftar notifikasi pengguna. Pengguna hanya melihat notifikasi miliknya. */
class NotifikasiController extends Controller
{
    public function index(Request $request)
    {
        $jenis = $request->query('jenis');

        $notifikasi = Notifikasi::where('user_id', $request->user()->id)
            ->when(array_key_exists((string) $jenis, Notifikasi::JENIS), fn ($q) => $q->where('jenis', $jenis))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('notifikasi.index', ['title' => 'Notifikasi', 'notifikasi' => $notifikasi, 'jenis' => $jenis]);
    }

    /** Tandai dibaca lalu buka halaman terkait (bila ada). */
    public function baca(Request $request, Notifikasi $notifikasi)
    {
        abort_unless($notifikasi->user_id === $request->user()->id, 403);

        $notifikasi->update(['dibaca_pada' => $notifikasi->dibaca_pada ?? now()]);

        return $notifikasi->url ? redirect($notifikasi->url) : redirect()->route('notifikasi.index');
    }

    /** Hapus satu notifikasi milik sendiri. */
    public function hapus(Request $request, Notifikasi $notifikasi)
    {
        abort_unless($notifikasi->user_id === $request->user()->id, 403);
        $notifikasi->delete();

        return back()->with('success', 'Notifikasi dihapus.');
    }

    /** Hapus semua notifikasi milik sendiri yang sudah dibaca. */
    public function hapusDibaca(Request $request)
    {
        $jumlah = Notifikasi::where('user_id', $request->user()->id)->whereNotNull('dibaca_pada')->delete();

        return back()->with('success', "{$jumlah} notifikasi yang sudah dibaca dihapus.");
    }

    public function bacaSemua(Request $request)
    {
        Notifikasi::where('user_id', $request->user()->id)->belumDibaca()->update(['dibaca_pada' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
