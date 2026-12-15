@extends('layouts.app')
@section('content')
@php
    $statusBadge = [
        'menunggu'   => 'bg-amber-100 text-amber-800',
        'disetujui'  => 'bg-green-100 text-green-700',
        'ditolak'    => 'bg-red-100 text-red-700',
        'dibatalkan' => 'bg-gray-200 text-gray-600',
    ];
    $urgensiBadge = [
        'normal'  => 'bg-gray-100 text-gray-700',
        'segera'  => 'bg-amber-50 border border-amber-300 text-amber-700',
        'darurat' => 'bg-red-600 text-white',
    ];
@endphp

<div class="max-w-4xl mx-auto space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ $permintaan->nomor_permintaan }}</h1>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $statusBadge[$permintaan->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $permintaan->labelStatus() }}</span>
                @if ($permintaan->isAlokasiSebagian())
                    <span class="rounded-full bg-amber-100 border border-amber-300 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">Alokasi Sebagian ({{ $permintaan->jumlah_dialokasikan }}/{{ $permintaan->jumlah_diminta }})</span>
                @endif
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $urgensiBadge[$permintaan->urgensi] ?? 'bg-gray-100 text-gray-700' }}">{{ $permintaan->labelUrgensi() }}</span>
            </div>
            <p class="mt-1 text-xs text-gray-500">Diajukan oleh {{ $permintaan->pemohon?->name ?? '-' }} pada {{ $permintaan->created_at->format('d-m-Y H:i') }}</p>
        </div>
        <div class="flex gap-2">
            @if ($permintaan->isMenunggu())
                <form method="POST" action="{{ route('petugas.permintaan.batal', $permintaan) }}" onsubmit="return confirm('Batalkan permintaan {{ $permintaan->nomor_permintaan }}?')">
                    @csrf @method('PATCH')
                    <button class="rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-100">Batalkan Permintaan</button>
                </form>
            @endif
            <a href="{{ route('petugas.permintaan.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700">Kembali</a>
        </div>
    </div>

    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">Rincian Kebutuhan Darah</h2>
        <dl class="grid gap-4 sm:grid-cols-3 text-xs">
            <div><dt class="text-gray-400">Rumah Sakit</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->nama_rs }}</dd></div>
            <div><dt class="text-gray-400">Golongan &amp; Rhesus</dt><dd class="mt-0.5 font-bold text-red-600">{{ $permintaan->golonganLengkap() }}</dd></div>
            <div><dt class="text-gray-400">Komponen</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->labelKomponen() }}</dd></div>
            <div><dt class="text-gray-400">Jumlah Diminta</dt><dd class="mt-0.5 font-bold text-gray-900">{{ $permintaan->jumlah_diminta }} kantong</dd></div>
            <div><dt class="text-gray-400">Nama Pasien</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->nama_pasien ?: '-' }}</dd></div>
            <div><dt class="text-gray-400">Indikasi / Diagnosa</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->diagnosa ?: '-' }}</dd></div>
        </dl>
        @if ($permintaan->catatan_rs)
            <div class="mt-4 rounded-lg bg-gray-50 p-3 text-xs text-gray-700">
                <span class="font-semibold">Catatan RS:</span> {{ $permintaan->catatan_rs }}
            </div>
        @endif
    </section>

    @if ($permintaan->status === 'ditolak')
        <section class="rounded-xl border border-red-200 bg-red-50 p-5 text-xs text-red-800">
            <h2 class="font-bold text-red-900">Permintaan Ditolak oleh UTD PMI</h2>
            <p class="mt-2"><span class="font-semibold">Alasan Penolakan:</span> {{ $permintaan->alasan_penolakan }}</p>
            @if ($permintaan->catatan_pmi)
                <p class="mt-1"><span class="font-semibold">Catatan Petugas PMI:</span> {{ $permintaan->catatan_pmi }}</p>
            @endif
            <p class="mt-2 text-[11px] text-red-700">Diproses oleh {{ $permintaan->pemroses?->name ?? 'Petugas PMI' }} pada {{ $permintaan->diproses_pada?->format('d-m-Y H:i') }}</p>
        </section>
    @endif

    @if ($permintaan->status === 'disetujui')
        <section class="rounded-xl border border-green-200 bg-white p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-bold text-green-800">Kantong Darah Dialokasikan (Urutan FEFO)</h2>
                    <p class="text-[11px] text-gray-500">Disetujui oleh {{ $permintaan->pemroses?->name ?? 'Petugas PMI' }} pada {{ $permintaan->diproses_pada?->format('d-m-Y H:i') }} • Status kantong: Reserved untuk pengambilan RS.</p>
                </div>
                <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-bold text-green-800">{{ $permintaan->jumlah_dialokasikan }} Kantong Siap Diambil</span>
            </div>

            @if ($permintaan->catatan_pmi)
                <div class="mb-3 rounded-lg bg-green-50 border border-green-200 p-3 text-xs text-green-900">
                    <span class="font-semibold">Catatan Petugas PMI:</span> {{ $permintaan->catatan_pmi }}
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b">
                        <tr>
                            <th class="p-3">#</th>
                            <th class="p-3">Kode Batch</th>
                            <th class="p-3">Golongan</th>
                            <th class="p-3">Komponen &amp; Volume</th>
                            <th class="p-3">Tanggal Kedaluwarsa</th>
                            <th class="p-3">Status Kantong</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($permintaan->alokasi as $idx => $a)
                        <tr class="border-b last:border-0">
                            <td class="p-3 text-gray-400">{{ $idx + 1 }}</td>
                            <td class="p-3 font-bold text-gray-900">{{ $a->kantong?->kode_batch }}</td>
                            <td class="p-3 font-semibold text-red-600">{{ $a->kantong?->golonganLengkap() }}</td>
                            <td class="p-3">{{ strtoupper((string) $a->kantong?->komponen) }} ({{ $a->kantong?->volume_ml }} ml)</td>
                            <td class="p-3">{{ $a->kantong?->tanggal_kedaluwarsa?->format('d-m-Y') }}</td>
                            <td class="p-3"><span class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-700">{{ \App\Models\KantongDarah::STATUS[$a->kantong?->status] ?? $a->kantong?->status }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
