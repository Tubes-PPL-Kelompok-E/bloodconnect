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
    $sel = 'rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs';
@endphp

<section class="rounded-xl border border-gray-200 bg-white p-5 mb-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Permintaan Darah ke UTD PMI</h1>
            <p class="mt-1 text-xs text-gray-500">{{ $rs?->nama ?? auth()->user()->instansi ?? 'Portal Rumah Sakit' }} • Pengajuan kebutuhan komponen darah dan pemantauan alokasi FEFO.</p>
        </div>
        <a href="{{ route('petugas.permintaan.create') }}" class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">+ Ajukan Permintaan Darah</a>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3">
            <p class="text-[11px] font-semibold text-amber-800">Menunggu Verifikasi</p>
            <p class="mt-1 text-2xl font-bold text-amber-900">{{ $ringkasan['menunggu'] }}</p>
        </div>
        <div class="rounded-lg border border-green-200 bg-green-50 p-3">
            <p class="text-[11px] font-semibold text-green-800">Disetujui &amp; Dialokasikan</p>
            <p class="mt-1 text-2xl font-bold text-green-900">{{ $ringkasan['disetujui'] }}</p>
        </div>
        <div class="rounded-lg border border-red-200 bg-red-50 p-3">
            <p class="text-[11px] font-semibold text-red-700">Ditolak</p>
            <p class="mt-1 text-2xl font-bold text-red-800">{{ $ringkasan['ditolak'] }}</p>
        </div>
    </div>
</section>

<form method="GET" class="rounded-xl border border-gray-200 bg-white p-4 mb-4 flex flex-wrap gap-2">
    <input name="q" value="{{ request('q') }}" placeholder="Cari nomor permintaan atau nama pasien..." class="flex-1 min-w-[200px] rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
    <select name="status" class="{{ $sel }}" onchange="this.form.submit()">
        <option value="">Semua Status</option>
        @foreach (\App\Models\PermintaanDarah::STATUS as $v => $l)
            <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
        @endforeach
    </select>
    <select name="urgensi" class="{{ $sel }}" onchange="this.form.submit()">
        <option value="">Semua Urgensi</option>
        @foreach (\App\Models\PermintaanDarah::URGENSI as $v => $l)
            <option value="{{ $v }}" @selected(request('urgensi') === $v)>{{ $l }}</option>
        @endforeach
    </select>
    <button class="rounded-lg bg-gray-800 px-4 py-2 text-xs font-semibold text-white">Cari</button>
</form>

<section class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b">
            <tr>
                <th class="p-4">Nomor Permintaan</th>
                <th class="p-4">Golongan / Komponen</th>
                <th class="p-4">Jumlah</th>
                <th class="p-4">Urgensi</th>
                <th class="p-4">Pasien / Diagnosa</th>
                <th class="p-4">Tanggal Ajuan</th>
                <th class="p-4">Status</th>
                <th class="p-4 text-right">Aksi</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($permintaan as $p)
            <tr class="border-b last:border-0 hover:bg-gray-50">
                <td class="p-4 font-bold text-gray-800">{{ $p->nomor_permintaan }}</td>
                <td class="p-4">
                    <span class="rounded border border-red-200 bg-red-50 px-2 py-0.5 font-semibold text-red-600">{{ $p->golonganLengkap() }}</span>
                    <span class="ml-1 font-semibold text-gray-700">{{ strtoupper($p->komponen) }}</span>
                </td>
                <td class="p-4">
                    <span class="font-bold text-gray-900">{{ $p->jumlah_diminta }}</span> kantong
                    @if ($p->status === 'disetujui')
                        <p class="text-[10px] text-green-700">Dialokasikan: {{ $p->jumlah_dialokasikan }}</p>
                    @endif
                </td>
                <td class="p-4">
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $urgensiBadge[$p->urgensi] ?? 'bg-gray-100 text-gray-700' }}">{{ $p->labelUrgensi() }}</span>
                </td>
                <td class="p-4 text-gray-600">
                    <p class="font-medium text-gray-800">{{ $p->nama_pasien ?: '-' }}</p>
                    <p class="text-[11px] text-gray-400 truncate max-w-[180px]">{{ $p->diagnosa ?: '' }}</p>
                </td>
                <td class="p-4 text-gray-500">{{ $p->created_at->format('d-m-Y H:i') }}</td>
                <td class="p-4">
                    <span class="rounded-full px-2.5 py-1 text-[10px] font-semibold {{ $statusBadge[$p->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $p->labelStatus() }}</span>
                </td>
                <td class="p-4 text-right">
                    <a href="{{ route('petugas.permintaan.show', $p) }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-[11px] font-semibold text-gray-700 hover:bg-gray-50">Detail</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="p-10 text-center text-gray-500">
                    {{ request()->hasAny(['q', 'status', 'urgensi']) ? 'Tidak ada permintaan darah yang sesuai filter.' : 'Belum ada pengajuan permintaan darah. Klik "+ Ajukan Permintaan Darah" untuk memulai.' }}
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $permintaan->links() }}</div>
@endsection
