@extends('layouts.app')
@section('content')
<section class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-5">
    <div>
        <h1 class="text-xl font-bold text-gray-900">Notifikasi</h1>
        <p class="mt-1 text-xs text-gray-500">Pemberitahuan dalam aplikasi untuk akun Anda.</p>
    </div>
    <div class="flex gap-2">
        <form method="POST" action="{{ route('notifikasi.baca-semua') }}">@csrf<button class="rounded-lg border px-4 py-2 text-xs font-semibold text-gray-700">Tandai semua dibaca</button></form>
        <form method="POST" action="{{ route('notifikasi.hapus-dibaca') }}" onsubmit="return confirm('Hapus semua notifikasi yang sudah dibaca?')">@csrf @method('DELETE')<button class="rounded-lg border px-4 py-2 text-xs font-semibold text-gray-700">Hapus yang sudah dibaca</button></form>
    </div>
</section>

<nav class="mb-4 flex flex-wrap gap-2 text-xs font-semibold">
    <a href="{{ route('notifikasi.index') }}" class="rounded-full border px-3 py-1.5 {{ ! $jenis ? 'border-red-600 bg-red-600 text-white' : 'border-gray-200 bg-white text-gray-600' }}">Semua</a>
    @foreach (\App\Models\Notifikasi::JENIS as $v => $l)
        <a href="{{ route('notifikasi.index', ['jenis' => $v]) }}" class="rounded-full border px-3 py-1.5 {{ $jenis === $v ? 'border-red-600 bg-red-600 text-white' : 'border-gray-200 bg-white text-gray-600' }}">{{ $l }}</a>
    @endforeach
</nav>

<div class="space-y-2">
@forelse ($notifikasi as $n)
    <div class="rounded-xl border p-4 text-xs {{ $n->sudahDibaca() ? 'border-gray-200 bg-white' : 'border-red-200 bg-red-50' }}">
    <a href="{{ route('notifikasi.baca', $n) }}" class="block">
        <div class="flex items-center justify-between gap-2">
            <p class="font-bold text-gray-900">{{ ! $n->sudahDibaca() ? '● ' : '' }}{{ $n->judul }}</p>
            <span class="text-gray-400">{{ $n->created_at->diffForHumans() }}</span>
        </div>
        <p class="mt-1 text-gray-600">{{ $n->pesan }}</p>
        <p class="mt-1 text-[10px] uppercase tracking-wide text-gray-400">{{ \App\Models\Notifikasi::JENIS[$n->jenis] ?? $n->jenis }}</p>
    </a>
    <form method="POST" action="{{ route('notifikasi.hapus', $n) }}" class="mt-2 text-right">@csrf @method('DELETE')<button class="text-[11px] font-semibold text-gray-500 hover:text-red-600">Hapus</button></form>
    </div>
@empty
    <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-xs text-gray-500">Belum ada notifikasi.</p>
@endforelse
</div>
<div class="mt-4">{{ $notifikasi->links() }}</div>
@endsection
