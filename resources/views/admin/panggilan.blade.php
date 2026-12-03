@extends('layouts.app')
@section('content')
@php
    $inp = 'rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs';
    $simbol = ['pos' => '+', 'neg' => '-'];
    $tone = ['terkirim' => 'bg-amber-100 text-amber-700', 'bersedia' => 'bg-green-100 text-green-700', 'tidak_bersedia' => 'bg-gray-200 text-gray-700', 'ditarik' => 'bg-gray-100 text-gray-500'];
@endphp
<section class="rounded-xl border border-gray-200 bg-white p-5 mb-4">
    <h1 class="text-xl font-bold text-gray-900">Panggil Pendonor (Matching)</h1>
    <p class="mt-2 text-xs text-gray-500">Cari pendonor yang cocok golongan darahnya, sudah memenuhi jeda donor, dan sekota; kirim panggilan sebagai notifikasi lalu pantau responsnya.</p>
</section>

<div class="grid gap-4 lg:grid-cols-3">
    <section class="lg:col-span-2 rounded-xl border border-gray-200 bg-white p-5">
        <form method="GET" action="{{ route('admin.panggilan') }}" class="flex flex-wrap items-end gap-3 text-xs">
            <div><label class="mb-1 block font-semibold">Golongan</label><select name="golongan" class="{{ $inp }}"><option value="">Pilih</option>@foreach (['A','B','AB','O'] as $g)<option value="{{ $g }}" @selected($golongan === $g)>{{ $g }}</option>@endforeach</select></div>
            <div><label class="mb-1 block font-semibold">Rhesus</label><select name="rhesus" class="{{ $inp }}"><option value="">Pilih</option><option value="pos" @selected($rhesus === 'pos')>Positif (+)</option><option value="neg" @selected($rhesus === 'neg')>Negatif (-)</option></select></div>
            <div><label class="mb-1 block font-semibold">Kota (kosongkan = semua)</label><input name="kota" value="{{ $kota }}" class="{{ $inp }}"></div>
            <button class="rounded-lg bg-gray-800 px-4 py-2 font-semibold text-white">Cari Pendonor</button>
        </form>

        @if ($golongan && $rhesus)
            <form method="POST" action="{{ route('admin.panggilan.store') }}" class="mt-5">
                @csrf
                <input type="hidden" name="golongan" value="{{ $golongan }}"><input type="hidden" name="rhesus" value="{{ $rhesus }}"><input type="hidden" name="kota" value="{{ $kota }}">
                <p class="mb-2 text-xs font-bold">{{ $kandidat->count() }} pendonor sesuai untuk golongan {{ $golongan }} ({{ $simbol[$rhesus] }})</p>
                @forelse ($kandidat as $p)
                    <label class="flex items-center gap-3 border-b py-2 text-xs">
                        <input type="checkbox" name="pendonor_ids[]" value="{{ $p->id }}" checked>
                        <span class="font-semibold">{{ $p->nama }}</span><span class="text-gray-500">{{ $p->kode_donor }} • {{ $p->kota }}</span>
                        <span class="ml-auto text-gray-400">Donor terakhir: {{ $p->tanggalDonorTerakhir()?->format('d M Y') ?? 'belum pernah' }}</span>
                    </label>
                @empty
                    <p class="rounded-lg bg-gray-50 p-3 text-xs text-gray-500">Tidak ada pendonor yang sesuai dan layak. Coba kosongkan filter kota.</p>
                @endforelse
                @if ($kandidat->isNotEmpty())
                    <label class="mt-4 mb-1 block text-xs font-semibold">Pesan panggilan</label>
                    <textarea name="pesan" rows="3" required class="w-full {{ $inp }}">Stok darah golongan {{ $golongan }} ({{ $simbol[$rhesus] }}) di UTD PMI menipis. Mohon kesediaan Anda untuk mendonor. Terima kasih.</textarea>
                    <button class="mt-3 rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">Kirim Panggilan</button>
                @endif
            </form>
        @else
            <p class="mt-5 rounded-lg bg-gray-50 p-3 text-xs text-gray-500">Pilih golongan dan rhesus, lalu klik Cari Pendonor.</p>
        @endif
    </section>

    <section class="rounded-xl border border-gray-200 bg-white p-5 text-xs">
        <h2 class="font-bold">Rekap Respons</h2>
        <div class="mt-3 grid grid-cols-4 gap-2 text-center">
            @foreach (\App\Models\PanggilanPendonor::STATUS as $v => $l)
                <div class="rounded-lg p-2 {{ $tone[$v] }}"><div class="text-lg font-bold">{{ $hitung[$v] ?? 0 }}</div><div class="text-[10px]">{{ $l }}</div></div>
            @endforeach
        </div>
    </section>
</div>

<section class="mt-4 rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <div class="flex flex-wrap items-center justify-between gap-2 p-4 text-xs">
        <span class="font-bold">Riwayat Panggilan</span>
        <form method="GET" action="{{ route('admin.panggilan') }}" class="flex items-center gap-2">
            <select name="status" class="{{ $inp }}" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach (\App\Models\PanggilanPendonor::STATUS as $v => $l)
                    <option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>
                @endforeach
            </select>
        </form>
    </div>
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-y bg-gray-50"><tr><th class="p-3">Dikirim</th><th class="p-3">Pendonor</th><th class="p-3">Gol.</th><th class="p-3">Pesan</th><th class="p-3">Status</th><th class="p-3">Direspons</th><th class="p-3">Aksi</th></tr></thead>
        <tbody>
        @forelse ($rekap as $c)
            <tr class="border-b last:border-0">
                <td class="p-3 text-gray-500">{{ $c->dikirim_pada->format('Y-m-d H:i') }}</td>
                <td class="p-3 font-semibold">{{ $c->pendonor->nama }}</td>
                <td class="p-3 font-bold text-red-600">{{ $c->golonganLengkap() }}</td>
                <td class="p-3 max-w-xs truncate text-gray-600" title="{{ $c->pesan }}">{{ $c->pesan }}</td>
                <td class="p-3"><span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tone[$c->status] }}">{{ \App\Models\PanggilanPendonor::STATUS[$c->status] }}</span></td>
                <td class="p-3 text-gray-500">{{ $c->direspons_pada?->format('Y-m-d H:i') ?? '-' }}</td>
                <td class="p-3">
                    @if ($c->status === 'terkirim')
                        <details class="mb-1">
                            <summary class="inline-block cursor-pointer rounded-md border border-gray-200 px-2 py-1 text-[10px] font-semibold text-gray-700 hover:bg-gray-50">Ubah</summary>
                            <form method="POST" action="{{ route('admin.panggilan.update', $c) }}" class="mt-2 w-64">
                                @csrf @method('PUT')
                                <textarea name="pesan" rows="3" required maxlength="500" class="w-full {{ $inp }}">{{ $c->pesan }}</textarea>
                                <button class="mt-1 rounded-md bg-gray-800 px-2 py-1 text-[10px] font-semibold text-white">Simpan</button>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('admin.panggilan.tarik', $c) }}" onsubmit="return confirm('Tarik panggilan ini?')">@csrf @method('DELETE')
                            <button class="rounded-md border border-red-200 px-2 py-1 text-[10px] font-semibold text-red-600 hover:bg-red-50">Tarik</button>
                        </form>
                    @else
                        <span class="text-gray-400">-</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-6 text-center text-gray-500">Belum ada panggilan dikirim.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $rekap->links() }}</div>
@endsection
