<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use Illuminate\Http\Request;
use RuntimeException;

/** Admin PMI membuat dan mengunduh backup. Pemulihan sengaja hanya lewat CLI (menimpa data). */
class BackupController extends Controller
{
    public function index(BackupService $backup)
    {
        return view('admin.backup', ['title' => 'Backup Basis Data', 'daftar' => $backup->daftar(), 'simpan' => config('bloodconnect.backup.simpan')]);
    }

    public function store(Request $request, BackupService $backup)
    {
        try {
            $nama = $backup->buat($request->user(), 'manual');
        } catch (RuntimeException $e) {
            return back()->withErrors(['backup' => $e->getMessage()]);
        }

        return back()->with('success', "Backup dibuat: $nama");
    }

    public function unduh(string $nama, BackupService $backup)
    {
        try {
            $path = $backup->path($nama);
        } catch (RuntimeException) {
            abort(404);
        }

        return response()->download($path, $nama);
    }
}
