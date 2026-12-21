@extends('layouts.app')
@section('content')
@php $tone = ['terkirim' => 'bg-amber-100 text-amber-700', 'bersedia' => 'bg-green-100 text-green-700', 'tidak_bersedia' => 'bg-gray-200 text-gray-700', 'ditarik' => 'bg-gray-100 text-gray-500']; @endphp
<section class="mx-auto max-w-xl rounded-xl border {{ $panggilan->sudahDijawab() ? 'border-gray-200' : 'border-red-300' }} bg-white p-6">
    <p class="text-xs font-bold text-red-700">PANGGILAN DONOR — golongan {{ $panggilan->golonganLengkap() }}</p>
    <p class="mt-3 text-sm text-gray-800">{{ $panggilan->pesan }}</p>
    <p class="mt-2 text-xs text-gray-500">Dikirim {{ $panggilan->dikirim_pada->translatedFormat('d F Y H:i') }}@if ($panggilan->pengirim) oleh {{ $panggilan->pengirim->name }}@endif @if ($utd) • {{ $utd->nama }}, {{ $utd->alamat }} ({{ $utd->telepon }})@endif</p>

    @if ($panggilan->status === 'ditarik')
        <p class="mt-5 rounded-lg p-3 text-xs font-semibold {{ $tone['ditarik'] }}">Panggilan ini sudah ditarik oleh UTD PMI. Anda tidak perlu menjawabnya.</p>
    @elseif ($panggilan->sudahDijawab())
        <p class="mt-5 rounded-lg p-3 text-xs font-semibold {{ $tone[$panggilan->status] }}">Jawaban Anda: {{ \App\Models\PanggilanPendonor::STATUS[$panggilan->status] }} ({{ $panggilan->direspons_pada->translatedFormat('d F Y H:i') }}). Jawaban tidak dapat diubah.</p>
    @else
        <form method="POST" action="{{ route('pendonor.panggilan.respons', $panggilan) }}" class="mt-5 flex flex-wrap gap-3" onsubmit="const f = this; setTimeout(() => f.querySelectorAll('button').forEach(b => b.disabled = true), 0)">
            @csrf
            <button name="jawaban" value="bersedia" class="rounded-lg bg-green-600 px-5 py-2.5 text-xs font-semibold text-white hover:bg-green-700">✓ Bersedia Mendonor</button>
            <button name="jawaban" value="tidak_bersedia" class="rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Tidak Bersedia</button>
        </form>
    @endif
    <a href="{{ route('pendonor.panggilan') }}" class="mt-5 inline-block text-xs font-semibold text-red-600">&larr; Semua panggilan</a>
</section>
@endsection
