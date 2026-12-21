@extends('layouts.app')
@section('content')
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Backup Basis Data</h1>
            <p class="mt-2 text-xs text-gray-500">Backup PostgreSQL otomatis harian (01:00) dan manual. Disimpan {{ $simpan }} backup terbaru. Pemulihan dilakukan lewat perintah <code class="rounded bg-gray-100 px-1">php artisan bloodconnect:restore</code> karena menimpa seluruh data.</p>
        </div>
        <form method="POST" action="{{ route('admin.backup.store') }}">@csrf<button class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">Buat Backup Sekarang</button></form>
    </div>
</section>
@if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">{{ $errors->first() }}</div>@endif
<section class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b bg-gray-50"><tr><th class="p-3">Berkas</th><th class="p-3">Ukuran</th><th class="p-3">Dibuat</th><th class="p-3"></th></tr></thead>
        <tbody>
        @forelse ($daftar as $d)
            <tr class="border-b last:border-0"><td class="p-3 font-semibold">{{ $d['nama'] }}</td><td class="p-3">{{ $d['ukuran'] }}</td><td class="p-3">{{ $d['waktu']->format('d M Y H:i') }}</td>
                <td class="p-3"><a href="{{ route('admin.backup.unduh', $d['nama']) }}" class="font-semibold text-blue-600">Unduh</a></td></tr>
        @empty
            <tr><td colspan="4" class="p-6 text-center text-gray-500">Belum ada backup.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
