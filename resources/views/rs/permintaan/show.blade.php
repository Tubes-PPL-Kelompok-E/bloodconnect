@extends('layouts.app')
@section('content')
@if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">{{ $errors->first() }}</div>@endif
@php
    $p = $permintaan; $cito = $p->prioritas === 'cito';
    $tone = ['menunggu' => 'bg-amber-100 text-amber-700', 'dalam_perjalanan' => 'bg-purple-100 text-purple-700', 'diterima' => 'bg-green-100 text-green-700', 'ditolak' => 'bg-gray-200 text-gray-600', 'dibatalkan' => 'bg-gray-200 text-gray-600'];
    $tahap = ['menunggu' => 1, 'dalam_perjalanan' => 2, 'diterima' => 3];
    $langkah = $tahap[$p->status] ?? 0;
    $luar = $p->suhuDiLuarRentang();
@endphp
<section class="mb-4 rounded-xl border bg-white p-5 {{ $cito ? 'border-red-300' : 'border-gray-200' }}">
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <span class="rounded px-2 py-1 text-[10px] font-bold {{ $cito ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ \App\Models\PermintaanDarah::PRIORITAS[$p->prioritas] }}</span>
        <h1 class="text-lg font-bold text-gray-900">Req #{{ $p->kode }}</h1>
        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tone[$p->status] }}">{{ \App\Models\PermintaanDarah::STATUS[$p->status] }}</span>
        @if ($p->stok_kurang && $p->status === 'menunggu')<span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Stok PMI kurang saat diajukan</span>@endif
    </div>
    <p class="mt-3 text-xs text-gray-700">Pasien <b class="text-red-600">{{ $p->nama_pasien }}</b> (RM {{ $p->no_rm }}{{ $p->ruang ? ', ' . $p->ruang : '' }}) • {{ $p->kebutuhanTeks() }} • Gol. {{ $p->golonganLengkap() }} • diajukan {{ $p->diajukan_pada->format('d M Y H:i') }}</p>
    @if ($p->status === 'ditolak')<p class="mt-2 rounded-lg bg-red-50 p-3 text-xs text-red-700">Alasan penolakan: {{ $p->alasan_penolakan }}</p>@endif
</section>

@if ($langkah)
@php
    $tl = [
        ['Diajukan', $p->diajukan_pada, true],
        ['Disetujui & kantong dialokasikan' . ($p->sebagian() ? " (sebagian: {$p->jumlah_dialokasi} dari {$p->jumlah})" : ''), $p->divalidasi_pada, $langkah >= 2],
        ['Dalam perjalanan' . ($p->estimasi_tiba_pada && $langkah === 2 ? ' - estimasi tiba ' . $p->estimasi_tiba_pada->format('d M H:i') : ''), $p->berangkat_pada, $langkah >= 2],
        ['Diterima RS', $p->selesai_pada, $langkah >= 3],
    ];
@endphp
<ol id="timeline" data-polling="{{ in_array($p->status, ['menunggu', 'dalam_perjalanan']) ? config('bloodconnect.polling_detik') : 0 }}" class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    @foreach ($tl as [$label, $waktu, $selesai])
        <li class="flex items-start gap-3 py-1.5 {{ $selesai ? 'text-green-700' : 'text-gray-400' }}">
            <span class="mt-0.5 inline-block h-4 w-4 rounded-full border text-center text-[10px] leading-4 {{ $selesai ? 'border-green-500 bg-green-500 text-white' : 'border-gray-300' }}">{{ $selesai ? '✓' : '' }}</span>
            <span><b>{{ $label }}</b>@if ($selesai && $waktu)<span class="ml-2 text-gray-500">{{ $waktu->format('d M Y H:i') }}</span>@endif</span>
        </li>
    @endforeach
</ol>
<script>
    (() => { const el = document.getElementById('timeline'); const d = el ? Number(el.dataset.polling) : 0; if (d > 0) setTimeout(() => location.reload(), d * 1000); })();
</script>
@endif

@if ($p->status === 'dalam_perjalanan')
<section class="mb-4 rounded-xl border border-purple-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Pelacakan Pengiriman (cold chain)</h2>
    <p class="mt-2">Kurir: <b>{{ $p->kurir_nama }}</b> ({{ $p->kurir_kendaraan }}) • Posisi terakhir: <b>{{ $p->posisi_terakhir ?? 'belum ada update' }}</b></p>
    <p class="mt-1">Suhu cold box: <b>{{ $p->suhu_cold_box !== null ? $p->suhu_cold_box . ' °C' : 'belum ada data' }}</b>
        @if ($luar === true)<span class="ml-2 rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-700">⚠ Di luar rentang aman ({{ config('bloodconnect.suhu_aman.min') }}–{{ config('bloodconnect.suhu_aman.maks') }} °C)</span>@elseif ($luar === false)<span class="ml-2 rounded-full bg-green-100 px-2 py-0.5 font-semibold text-green-700">Aman</span>@endif</p>
    @if ($p->estimasi_tiba_pada)<p class="mt-1">Estimasi tiba: <b>{{ $p->estimasi_tiba_pada->format('d M Y H:i') }}</b></p>@endif
    @if ($p->kondisi_bermasalah)<p class="mt-2 rounded-lg bg-amber-50 p-3 text-amber-800">Laporan masalah Anda telah dikirim ke Petugas: {{ $p->catatan_penerimaan }}</p>@endif
    <form method="POST" action="{{ route('rs.permintaan.konfirmasi', $p) }}" class="mt-4 space-y-2">
        @csrf
        <label class="mr-4"><input type="radio" name="kondisi" value="baik" checked> Kantong sesuai</label>
        <label><input type="radio" name="kondisi" value="bermasalah"> Kantong tidak sesuai / bermasalah</label>
        <input name="catatan" maxlength="500" placeholder="Catatan (wajib bila bermasalah)" class="block w-full rounded-lg border border-gray-200 px-3 py-2">
        <button class="rounded-lg bg-green-600 px-4 py-2 font-semibold text-white hover:bg-green-700">Kirim Konfirmasi</button>
    </form>
</section>
@endif

@if ($p->status === 'diterima')
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Catatan Kondisi Kantong yang Diterima</h2>
    <form method="POST" action="{{ route('rs.permintaan.catatan', $p) }}" class="mt-3 space-y-2">
        @csrf @method('PATCH')
        <textarea name="catatan" rows="3" maxlength="500" placeholder="Contoh: kantong utuh, suhu cold box sesuai." class="w-full rounded-lg border border-gray-200 px-3 py-2">{{ old('catatan', $p->catatan_penerimaan) }}</textarea>
        <button class="rounded-lg bg-gray-800 px-4 py-2 font-semibold text-white">Simpan Catatan</button>
    </form>
    <form method="POST" action="{{ route('rs.permintaan.batalkan-konfirmasi', $p) }}" onsubmit="return confirm('Batalkan konfirmasi penerimaan {{ $p->kode }}? Status kembali Dalam Perjalanan.')" class="mt-3 border-t pt-3">
        @csrf
        <button class="rounded-lg border border-red-300 px-4 py-2 font-semibold text-red-600 hover:bg-red-50">Batalkan Konfirmasi (salah konfirmasi)</button>
    </form>
</section>
@endif

@if ($p->kantong->isNotEmpty())
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Kantong dialokasikan (FEFO)</h2>
    <ul class="mt-2 divide-y">@foreach ($p->kantong as $k)<li class="py-2">{{ $k->kode_batch }} • {{ $k->golonganLengkap() }} {{ strtoupper($k->komponen) }} • exp {{ $k->tanggal_kedaluwarsa->format('d M Y') }}</li>@endforeach</ul>
</section>
@endif

<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Jejak aktivitas</h2>
    <ul class="mt-2 divide-y">@forelse ($audit as $a)<li class="py-2"><span class="text-gray-400">{{ $a->created_at->format('d M H:i') }}</span> — {{ $a->ringkasan }}</li>@empty<li class="py-2 text-gray-500">Belum ada aktivitas.</li>@endforelse</ul>
</section>

<div class="flex gap-2 text-xs font-semibold">
    <a href="{{ route('rs.permintaan') }}" class="rounded border px-3 py-2 text-gray-700">&larr; Daftar Permintaan</a>
    @if ($p->status === 'menunggu')
        <form method="POST" action="{{ route('rs.permintaan.batalkan', $p) }}" onsubmit="return confirm('Batalkan permintaan ini?')">@csrf @method('PATCH')<button class="rounded border border-red-300 px-3 py-2 text-red-600">Batalkan Permintaan</button></form>
    @endif
</div>
@endsection
