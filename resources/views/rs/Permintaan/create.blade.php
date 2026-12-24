@extends('layouts.app')
@section('content')
@php
    $inp = 'w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500';
    $komponen = \App\Models\KantongDarah::KOMPONEN;
    $p = $permintaan ?? null;   // terisi hanya pada halaman Ubah Permintaan
    $ubah = $p !== null;
@endphp
<div class="grid gap-4 lg:grid-cols-3">
<form method="POST" action="{{ $ubah ? route('rs.permintaan.update', $p) : route('rs.permintaan.store') }}" class="lg:col-span-2 rounded-xl border border-gray-200 bg-white p-5 space-y-4">
    @csrf
    @if ($ubah) @method('PUT') @endif
    <div><h1 class="text-xl font-bold text-gray-900">{{ $ubah ? 'Ubah Permintaan Darah' : 'Ajukan Permintaan Darah' }}</h1><p class="mt-1 text-xs text-gray-500">{{ $rs?->nama ?? 'Rumah sakit belum terhubung' }} → UTD PMI</p></div>

    <fieldset class="grid grid-cols-2 gap-3 text-xs">
        <legend class="mb-1 font-semibold">Prioritas</legend>
        <label class="flex items-center gap-2 rounded-lg border p-3"><input type="radio" name="prioritas" value="rutin" @checked(old('prioritas', $p?->prioritas ?? 'rutin') === 'rutin')> Rutin / terencana</label>
        <label class="flex items-center gap-2 rounded-lg border border-red-200 p-3"><input type="radio" name="prioritas" value="cito" @checked(old('prioritas', $p?->prioritas) === 'cito')> <b class="text-red-600">CITO / darurat</b></label>
    </fieldset>

    <div class="grid gap-4 sm:grid-cols-3">
        <div><label class="mb-1 block text-xs font-semibold">Nama pasien</label><input name="nama_pasien" value="{{ old('nama_pasien', $p?->nama_pasien) }}" required class="{{ $inp }}"></div>
        <div><label class="mb-1 block text-xs font-semibold">No. rekam medis</label><input name="no_rm" value="{{ old('no_rm', $p?->no_rm) }}" required class="{{ $inp }}"></div>
        <div><label class="mb-1 block text-xs font-semibold">Ruang</label><input name="ruang" value="{{ old('ruang', $p?->ruang) }}" class="{{ $inp }}"></div>
    </div>
    <div class="grid gap-4 sm:grid-cols-4">
        <div><label class="mb-1 block text-xs font-semibold">Komponen</label><select name="komponen" id="f-komponen" class="{{ $inp }}">@foreach ($komponen as $v => $l)<option value="{{ $v }}" @selected(old('komponen', $p?->komponen ?? 'prc') === $v)>{{ strtoupper($v) }}</option>@endforeach</select></div>
        <div><label class="mb-1 block text-xs font-semibold">Golongan</label><select name="golongan" id="f-golongan" class="{{ $inp }}">@foreach (['A','B','AB','O'] as $g)<option value="{{ $g }}" @selected(old('golongan', $p?->golongan ?? 'A') === $g)>{{ $g }}</option>@endforeach</select></div>
        <div><label class="mb-1 block text-xs font-semibold">Rhesus</label><select name="rhesus" id="f-rhesus" class="{{ $inp }}"><option value="pos" @selected(old('rhesus', $p?->rhesus ?? 'pos') === 'pos')>Positif (+)</option><option value="neg" @selected(old('rhesus', $p?->rhesus) === 'neg')>Negatif (-)</option></select></div>
        <div><label class="mb-1 block text-xs font-semibold">Jumlah kantong</label><input type="number" name="jumlah" id="f-jumlah" min="1" max="50" value="{{ old('jumlah', $p?->jumlah ?? 1) }}" required class="{{ $inp }}"></div>
    </div>
    <p id="info-stok" class="rounded-lg bg-gray-50 p-3 text-xs text-gray-600" aria-live="polite"></p>
    <button class="rounded-lg bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700">{{ $ubah ? 'Simpan Perubahan' : 'Kirim Permintaan' }}</button>
</form>

<section class="rounded-xl border border-gray-200 bg-white p-5 text-xs">
    <h2 class="font-bold">Stok siap UTD PMI</h2>
    <table class="mt-3 w-full">
        <thead class="text-left text-[10px] uppercase text-gray-500"><tr><th class="py-1">Gol.</th>@foreach ($komponen as $v => $l)<th>{{ strtoupper($v) }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach (['A','B','AB','O'] as $g) @foreach (['pos' => '+', 'neg' => '-'] as $r => $s)
            <tr class="border-t"><td class="py-1 font-semibold">{{ $g }} ({{ $s }})</td>@foreach ($komponen as $v => $l)<td>{{ $stok["$g|$r|$v"] ?? 0 }}</td>@endforeach</tr>
        @endforeach @endforeach
        </tbody>
    </table>
</section>
</div>

@push('scripts')
<script>
    const STOK = @json($stok);
    const f = (id) => document.getElementById(id);
    function infoStok() {
        const siap = STOK[`${f('f-golongan').value}|${f('f-rhesus').value}|${f('f-komponen').value}`] || 0;
        const minta = parseInt(f('f-jumlah').value || 0, 10);
        const el = f('info-stok');
        el.textContent = siap >= minta
            ? `Stok siap UTD PMI: ${siap} kantong (cukup untuk ${minta} kantong).`
            : `Stok siap UTD PMI: ${siap} kantong, kurang dari ${minta}. Permintaan tetap dapat diajukan dan akan ditandai stok kurang.`;
        el.className = 'rounded-lg p-3 text-xs ' + (siap >= minta ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-800');
    }
    ['f-golongan', 'f-rhesus', 'f-komponen', 'f-jumlah'].forEach(id => f(id).addEventListener('input', infoStok));
    infoStok();
</script>
@endpush
@endsection
