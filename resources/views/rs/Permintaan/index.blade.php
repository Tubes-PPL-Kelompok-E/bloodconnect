@extends('layouts.app')
@section('content')
@php
    $tone = ['menunggu' => 'bg-amber-100 text-amber-700', 'dalam_perjalanan' => 'bg-purple-100 text-purple-700', 'diterima' => 'bg-green-100 text-green-700', 'ditolak' => 'bg-gray-200 text-gray-600', 'dibatalkan' => 'bg-gray-200 text-gray-600'];
@endphp
<section class="mb-4 flex flex-wrap items-start justify-between gap-3 rounded-xl border border-gray-200 bg-white p-5">
    <div><h1 class="text-xl font-bold text-gray-900">Permintaan Darah Saya</h1><p class="mt-1 text-xs text-gray-500">{{ $rs?->nama ?? 'Rumah sakit belum terhubung' }}</p></div>
    <a href="{{ route('rs.permintaan.create') }}" class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">+ Buat Permintaan Darah</a>
</section>
<nav class="mb-4 flex flex-wrap gap-2 text-xs font-semibold">
    <a href="{{ route('rs.permintaan') }}" class="rounded-full border px-3 py-1.5 {{ ! $status ? 'border-red-600 bg-red-600 text-white' : 'border-gray-200 bg-white text-gray-600' }}">Semua ({{ $hitung->sum() }})</a>
    @foreach (\App\Models\PermintaanDarah::STATUS as $v => $l)
        <a href="{{ route('rs.permintaan', ['status' => $v]) }}" class="rounded-full border px-3 py-1.5 {{ $status === $v ? 'border-red-600 bg-red-600 text-white' : 'border-gray-200 bg-white text-gray-600' }}">{{ $l }} ({{ $hitung[$v] ?? 0 }})</a>
    @endforeach
</nav>
<div class="space-y-3">
@forelse ($permintaan as $p)
    @php $cito = $p->prioritas === 'cito'; @endphp
    <a href="{{ route('rs.permintaan.show', $p) }}" class="block rounded-xl border bg-white p-4 text-xs {{ $cito ? 'border-red-300' : 'border-gray-200' }}">
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded px-2 py-1 text-[10px] font-bold {{ $cito ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ \App\Models\PermintaanDarah::PRIORITAS[$p->prioritas] }}</span>
            <span class="font-bold">Req #{{ $p->kode }}</span>
            <span class="text-gray-400">{{ $p->diajukan_pada->format('d M Y H:i') }}</span>
            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tone[$p->status] }}">{{ \App\Models\PermintaanDarah::STATUS[$p->status] }}</span>
        </div>
        <p class="mt-2 font-bold text-gray-800">Pasien: <span class="text-red-600">{{ $p->nama_pasien }}</span> <span class="font-normal text-gray-500">{{ $p->kebutuhanTeks() }} • Gol. {{ $p->golonganLengkap() }}</span></p>
    </a>
@empty
    <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-xs text-gray-500">Belum ada permintaan darah.</p>
@endforelse
</div>
<div class="mt-4">{{ $permintaan->links() }}</div>
@endsection
