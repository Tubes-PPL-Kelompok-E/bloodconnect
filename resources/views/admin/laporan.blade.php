@extends('layouts.app')
@section('content')
@php
    $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $q = ['tahun' => $tahun, 'bulan' => $bulan];
@endphp
<section class="rounded-xl border border-gray-200 bg-white p-5 mb-4">
    <h1 class="text-xl font-bold text-gray-900">Laporan Pasokan &amp; Jejak Audit Transaksi</h1>
    <p class="mt-2 text-xs text-gray-500">Rekap bulanan rantai pasok dan log transaksi tambah-saja (append-only). Angka rekap dihitung dari log transaksi pada periode yang dipilih.</p>
</section>

<div class="flex gap-6 border-b border-gray-200 mb-4 text-xs font-semibold">
    <button data-tab="rekap" class="tab pb-3 border-b-2 border-red-600 text-red-600">Rekap Bulanan Pasokan</button>
    <button data-tab="audit" class="tab pb-3 border-b-2 border-transparent text-gray-500">Jejak Audit Transaksi Darah</button>
</div>

<section id="rekap" class="rounded-xl border border-gray-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-2 p-4">
        <form method="GET" action="{{ route('admin.laporan') }}" class="flex items-center gap-2 text-xs">
            Periode:
            <select name="bulan" class="rounded border px-2 py-1.5">@foreach ($namaBulan as $n => $b)<option value="{{ $n }}" @selected($n === $bulan)>{{ $b }}</option>@endforeach</select>
            <select name="tahun" class="rounded border px-2 py-1.5">@foreach (range(now()->year, now()->year - 3) as $t)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endforeach</select>
            <button class="rounded bg-gray-800 px-3 py-1.5 font-semibold text-white">Tampilkan</button>
        </form>
        <div class="flex gap-2 text-xs font-semibold">
            <a href="{{ route('admin.laporan.ekspor', ['format' => 'xlsx'] + $q) }}" class="rounded border border-green-300 bg-green-50 px-3 py-2 text-green-700">Ekspor Excel (.xlsx)</a>
            <a href="{{ route('admin.laporan.ekspor', ['format' => 'csv'] + $q) }}" class="rounded border px-3 py-2 text-gray-700">Ekspor CSV</a>
        </div>
    </div>

    @unless ($rekap['ada_transaksi'])
        <p class="mx-4 mb-3 rounded-lg bg-gray-50 p-3 text-xs text-gray-500">Tidak ada transaksi pada {{ $namaBulan[$bulan] }} {{ $tahun }}. Nilai ditampilkan sebagai nol.</p>
    @endunless

    <div class="overflow-x-auto">
    <table id="tblRekap" class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-y">
            <tr><th class="p-3">Golongan Darah</th><th class="p-3">Kantong Masuk</th><th class="p-3">Keluar (Terkirim RS)</th><th class="p-3">Kedaluwarsa</th><th class="p-3">Dimusnahkan</th><th class="p-3 text-right">Stok Siap (Ready)</th></tr>
        </thead>
        <tbody>
        @foreach ($rekap['baris'] as $b)
            <tr class="border-b">
                <td class="p-3 font-semibold">{{ $b['golongan'] }}</td>
                <td class="p-3 font-semibold text-blue-600">{{ $b['masuk'] > 0 ? '+' : '' }}{{ $b['masuk'] }}</td>
                <td class="p-3 font-semibold text-green-600">{{ $b['keluar'] > 0 ? '-' : '' }}{{ $b['keluar'] }}</td>
                <td class="p-3 font-semibold text-amber-600">{{ $b['kedaluwarsa'] }}</td>
                <td class="p-3 font-semibold text-red-600">{{ $b['dimusnahkan'] }}</td>
                <td class="p-3 text-right font-bold">{{ $b['stok_siap'] }}</td>
            </tr>
        @endforeach
            @php $t = $rekap['total']; @endphp
            <tr class="bg-gray-50 font-bold">
                <td class="p-3 uppercase">{{ $t['golongan'] }}</td>
                <td class="p-3 text-blue-600">{{ $t['masuk'] > 0 ? '+' : '' }}{{ $t['masuk'] }}</td><td class="p-3 text-green-600">{{ $t['keluar'] > 0 ? '-' : '' }}{{ $t['keluar'] }}</td>
                <td class="p-3 text-amber-600">{{ $t['kedaluwarsa'] }}</td><td class="p-3 text-red-600">{{ $t['dimusnahkan'] }}</td>
                <td class="p-3 text-right">{{ $t['stok_siap'] }}</td>
            </tr>
        </tbody>
    </table>
    </div>
    <p class="p-4 text-[11px] text-gray-400">Stok Siap adalah kondisi saat ini (bukan akhir bulan). Periode: {{ $namaBulan[$bulan] }} {{ $tahun }}.</p>
</section>

<section id="audit" class="hidden rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b">
            <tr><th class="p-3">Waktu</th><th class="p-3">Pelaku</th><th class="p-3">Aksi</th><th class="p-3">Keterangan</th></tr>
        </thead>
        <tbody>
        @forelse ($audit as $log)
            <tr class="border-b last:border-0">
                <td class="p-3 text-gray-500 whitespace-nowrap">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                <td class="p-3">{{ $log->nama_pengguna ?? 'Sistem' }}</td>
                <td class="p-3 font-semibold">{{ $log->labelAksi() }}</td>
                <td class="p-3 text-gray-500">{{ $log->ringkasan }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-6 text-center text-gray-500">Belum ada transaksi tercatat.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="p-3 text-[11px] text-gray-400">Menampilkan 25 transaksi terbaru. Log bersifat tambah-saja dan tidak dapat diubah atau dihapus.</p>
</section>

<script>
    document.querySelectorAll('.tab').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('.tab').forEach(t => {
            const on = t === b;
            t.classList.toggle('border-red-600', on); t.classList.toggle('text-red-600', on);
            t.classList.toggle('border-transparent', !on); t.classList.toggle('text-gray-500', !on);
        });
        document.getElementById('rekap').classList.toggle('hidden', b.dataset.tab !== 'rekap');
        document.getElementById('audit').classList.toggle('hidden', b.dataset.tab !== 'audit');
    }));
</script>
@endsection
