@extends('layouts.app')
@section('content')
@php $inp = 'rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs'; @endphp
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <h1 class="text-xl font-bold text-gray-900">Log Audit</h1>
    <p class="mt-2 text-xs text-gray-500">Telusuri log transaksi darah. Log bersifat tambah-saja, tidak dapat diubah atau dihapus dari antarmuka.</p>
</section>

@if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">{{ $errors->first() }}</div>@endif

<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <form method="GET" action="{{ route('admin.log') }}" class="flex flex-wrap items-end gap-3 text-xs">
        <div><label class="mb-1 block font-semibold">Dari tanggal</label><input type="date" name="dari" value="{{ $f['dari'] }}" class="{{ $inp }}"></div>
        <div><label class="mb-1 block font-semibold">Sampai tanggal</label><input type="date" name="sampai" value="{{ $f['sampai'] }}" class="{{ $inp }}"></div>
        <div><label class="mb-1 block font-semibold">Pengguna</label><input name="pengguna" value="{{ $f['pengguna'] }}" class="{{ $inp }}" placeholder="nama"></div>
        <div><label class="mb-1 block font-semibold">Entitas</label>
            <select name="entitas" class="{{ $inp }}"><option value="">Semua</option>@foreach (\App\Models\LogTransaksi::ENTITAS as $k => $l)<option value="{{ $k }}" @selected($f['entitas'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="mb-1 block font-semibold">Aksi</label>
            <select name="aksi" class="{{ $inp }}"><option value="">Semua</option>@foreach (\App\Models\LogTransaksi::AKSI as $k => $l)<option value="{{ $k }}" @selected($f['aksi'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <button class="rounded-lg bg-gray-800 px-4 py-2 font-semibold text-white">Terapkan</button>
        <a href="{{ route('admin.log') }}" class="px-2 py-2 text-gray-500">Reset</a>
        <a href="{{ route('admin.backup') }}" class="ml-auto rounded-lg border border-gray-300 px-3 py-2 font-semibold text-gray-700">Backup Basis Data</a>
    </form>
    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
        <span class="text-gray-500">Ekspor sesuai filter (maks. {{ number_format($batas) }} baris):</span>
        <a href="{{ route('admin.log.ekspor', ['format' => 'xlsx'] + array_filter($f)) }}" class="rounded-lg border border-green-600 px-3 py-1.5 font-semibold text-green-700">Excel</a>
        <a href="{{ route('admin.log.ekspor', ['format' => 'csv'] + array_filter($f)) }}" class="rounded-lg border border-gray-400 px-3 py-1.5 font-semibold text-gray-700">CSV</a>
    </div>
</section>

<section class="rounded-xl border border-gray-200 bg-white p-5 text-xs">
    @forelse ($logs as $l)
        <a href="{{ route('admin.log.show', $l) }}" class="flex flex-wrap items-start gap-x-3 border-b py-2 hover:bg-gray-50">
            <span class="w-14 shrink-0 text-gray-400">#{{ $l->id }}</span>
            <span class="w-36 shrink-0 text-gray-500">{{ $l->created_at->format('d M Y H:i') }}</span>
            <span class="w-32 shrink-0 font-semibold">{{ $l->nama_pengguna ?? 'Sistem' }}</span>
            <span class="shrink-0 rounded bg-gray-100 px-2 py-0.5 text-[10px] font-semibold">{{ $l->labelAksi() }}</span>
            <span class="min-w-0 flex-1 text-gray-700">{{ $l->ringkasan }}</span>
        </a>
    @empty
        <p class="py-6 text-center text-gray-500">Data log tidak ditemukan untuk filter ini.</p>
    @endforelse
    <div class="mt-4">{{ $logs->links() }}</div>
</section>
@endsection
