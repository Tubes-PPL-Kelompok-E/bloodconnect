@extends('layouts.app')
@section('content')
@php $tone = ['terkirim' => 'bg-amber-100 text-amber-700', 'bersedia' => 'bg-green-100 text-green-700', 'tidak_bersedia' => 'bg-gray-200 text-gray-700', 'ditarik' => 'bg-gray-100 text-gray-500']; @endphp
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5"><h1 class="text-xl font-bold text-gray-900">Panggilan Donor</h1><p class="mt-1 text-xs text-gray-500">Permintaan UTD PMI agar Anda mendonor saat stok golongan darah Anda menipis.</p></section>
<div class="space-y-2">
@forelse ($panggilan as $c)
    <a href="{{ route('pendonor.panggilan.show', $c) }}" class="block rounded-xl border bg-white p-4 text-xs {{ $c->sudahDijawab() ? 'border-gray-200' : 'border-red-300' }}">
        <div class="flex items-center justify-between gap-2"><p class="font-bold">Golongan {{ $c->golonganLengkap() }}</p><span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tone[$c->status] }}">{{ \App\Models\PanggilanPendonor::STATUS[$c->status] }}</span></div>
        <p class="mt-1 text-gray-600">{{ $c->pesan }}</p><p class="mt-1 text-gray-400">{{ $c->dikirim_pada->translatedFormat('d F Y H:i') }}</p>
    </a>
@empty
    <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-xs text-gray-500">Belum ada panggilan untuk Anda.</p>
@endforelse
</div>
<div class="mt-4">{{ $panggilan->links() }}</div>
@endsection
