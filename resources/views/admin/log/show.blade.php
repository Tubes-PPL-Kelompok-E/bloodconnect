@extends('layouts.app')
@section('content')
@php
    $json = fn ($v) => $v ? json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '-';
@endphp
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h1 class="text-lg font-bold text-gray-900">Log #{{ $log->id }} • {{ $log->labelAksi() }}</h1>
    <p class="mt-2 text-gray-700">{{ $log->ringkasan }}</p>
    <dl class="mt-3 grid gap-2 sm:grid-cols-2">
        <div><dt class="text-gray-400">Waktu</dt><dd class="font-semibold">{{ $log->created_at->format('d M Y H:i:s') }}</dd></div>
        <div><dt class="text-gray-400">Pengguna</dt><dd class="font-semibold">{{ $log->nama_pengguna ?? 'Sistem' }}</dd></div>
        <div><dt class="text-gray-400">Entitas</dt><dd class="font-semibold">{{ \App\Models\LogTransaksi::ENTITAS[$log->entitas_tipe] ?? $log->entitas_tipe }} {{ $log->entitas_id ? '#' . $log->entitas_id : '' }}</dd></div>
        <div><dt class="text-gray-400">Alamat IP</dt><dd class="font-semibold">{{ $log->ip_address ?? '-' }}</dd></div>
    </dl>
    <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <div><p class="mb-1 font-semibold">Nilai sebelum</p><pre class="overflow-x-auto rounded-lg bg-gray-50 p-3">{{ $json($log->nilai_lama) }}</pre></div>
        <div><p class="mb-1 font-semibold">Nilai sesudah</p><pre class="overflow-x-auto rounded-lg bg-gray-50 p-3">{{ $json($log->nilai_baru) }}</pre></div>
    </div>
</section>

<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Catatan tinjauan</h2>
    <ul class="mt-2 divide-y">
        @forelse ($log->catatanTinjauan as $c)
            <li class="py-2"><span class="text-gray-400">{{ $c->created_at->format('d M Y H:i') }} • {{ $c->nama_pengguna }}</span><p class="mt-1">{{ $c->catatan }}</p></li>
        @empty
            <li class="py-2 text-gray-500">Belum ada catatan tinjauan.</li>
        @endforelse
    </ul>
    @if ($errors->any())<p class="mt-2 text-red-600">{{ $errors->first() }}</p>@endif
    <form method="POST" action="{{ route('admin.log.catatan', $log) }}" class="mt-3">
        @csrf
        <textarea name="catatan" rows="3" required maxlength="1000" class="w-full rounded-lg border border-gray-200 px-3 py-2" placeholder="Tulis hasil tinjauan. Catatan tidak dapat diubah atau dihapus setelah disimpan."></textarea>
        <button class="mt-2 rounded-lg bg-gray-800 px-4 py-2 font-semibold text-white">Simpan Catatan</button>
    </form>
</section>
<a href="{{ route('admin.log') }}" class="text-xs font-semibold text-gray-700">&larr; Kembali ke Log Audit</a>
@endsection
