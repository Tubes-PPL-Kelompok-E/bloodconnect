@extends('layouts.app')
@section('content')
@php
    $tone = ['menunggu' => 'bg-amber-100 text-amber-700', 'dalam_perjalanan' => 'bg-purple-100 text-purple-700', 'diterima' => 'bg-green-100 text-green-700', 'ditolak' => 'bg-gray-200 text-gray-600', 'dibatalkan' => 'bg-gray-200 text-gray-600'];
    $statKatalog = ['Tersedia' => 'bg-green-100 text-green-700', 'Terbatas' => 'bg-amber-100 text-amber-700', 'Kosong' => 'bg-red-100 text-red-700'];
@endphp
<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Dashboard Layanan Bank Darah RS</h1>
        <p class="mt-1 text-xs text-gray-500">{{ $rs?->nama ?? 'Rumah sakit belum terhubung' }} • Sistem pemesanan darah terintegrasi ke UTD PMI • status real-time</p>
    </div>
    <a href="{{ route('rs.permintaan.create') }}" class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">+ Buat Permintaan Darah</a>
</div>

@unless ($rs)
    <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">Akun Anda belum cocok dengan data rumah sakit (nama instansi pada akun harus sama dengan nama rumah sakit di Data Instansi). Hubungi Admin PMI.</div>
@endunless

<div class="mb-6 grid gap-4 md:grid-cols-4">
    @foreach ([['TOTAL REQUEST BULAN INI', $hitung['bulan_ini'], 'Kantong Darah', 'border-blue-500 bg-blue-50 text-blue-700'], ['DALAM PROSES PMI', $hitung['diproses'], 'Menunggu Verifikasi', 'border-amber-500 bg-amber-50 text-amber-700'], ['SEDANG DIKIRIM', $hitung['dikirim'], 'Dalam Perjalanan', 'border-purple-500 bg-purple-50 text-purple-700'], ['SELESAI / DITERIMA', $hitung['selesai'], 'Bulan Ini', 'border-green-500 bg-green-50 text-green-700']] as [$l, $n, $s, $t])
        <div class="rounded-xl border-l-4 p-5 shadow-sm {{ $t }}"><p class="text-[11px] font-bold tracking-wide">{{ $l }}</p><p class="mt-2 text-3xl font-bold">{{ $n }}</p><p class="text-[11px]">{{ $s }}</p></div>
    @endforeach
</div>

<div class="grid gap-4 lg:grid-cols-3">
    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <h2 class="text-xs font-bold text-gray-800">KATALOG STOK UTD PMI <span class="ml-1 rounded-full bg-green-100 px-2 py-0.5 text-[10px] text-green-700">Live</span></h2>
        <div class="mt-3 space-y-2">
            @foreach ($katalog as $k)
                <div class="flex items-center justify-between rounded-lg border p-3 text-xs">
                    <div><p class="font-bold">Golongan {{ $k['golongan'] }}</p><p class="text-gray-500">PRC: {{ $k['prc'] }} | WB: {{ $k['wb'] }} • Total siap: {{ $k['total'] }}</p></div>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $statKatalog[$k['status']] }}">{{ $k['status'] }}</span>
                </div>
            @endforeach
        </div>
        <p class="mt-3 text-[11px] text-gray-400">Tampilan baca-saja. Ringkasan global: {{ $data['ringkasan']['siap_pakai'] }} kantong siap pakai.</p>
    </section>

    <section class="lg:col-span-2 space-y-3">
        @forelse ($permintaan as $p)
            @php $cito = $p->prioritas === 'cito'; @endphp
            <a href="{{ route('rs.permintaan.show', $p) }}" class="block rounded-xl border bg-white p-4 text-xs {{ $cito ? 'border-red-300' : 'border-gray-200' }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded px-2 py-1 text-[10px] font-bold {{ $cito ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ \App\Models\PermintaanDarah::PRIORITAS[$p->prioritas] }}</span>
                    <span class="font-bold">Req #{{ $p->kode }}</span>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tone[$p->status] }}">{{ \App\Models\PermintaanDarah::STATUS[$p->status] }}</span>
                </div>
                <p class="mt-2 font-bold text-gray-800">Pasien: <span class="text-red-600">{{ $p->nama_pasien }}</span> <span class="font-normal text-gray-500">{{ $p->kebutuhanTeks() }} • Gol. {{ $p->golonganLengkap() }}</span></p>
                @if ($p->status === 'dalam_perjalanan')<p class="mt-1 text-gray-600">Kurir: {{ $p->kurir_nama }} • Posisi: {{ $p->posisi_terakhir ?? 'belum ada update' }}</p>@endif
            </a>
        @empty
            <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-xs text-gray-500">Belum ada permintaan darah dari rumah sakit Anda.</p>
        @endforelse
        <a href="{{ route('rs.permintaan') }}" class="block text-center text-xs font-semibold text-red-600">Lihat semua permintaan &rarr;</a>
    </section>
</div>
@endsection
