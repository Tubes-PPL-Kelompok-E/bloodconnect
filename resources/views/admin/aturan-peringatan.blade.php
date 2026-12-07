@extends('layouts.app')
@section('content')
@php
    $inp = 'rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs';
    $rentang = \App\Models\AturanPeringatan::RENTANG;
    $satuan = \App\Models\AturanPeringatan::SATUAN;
@endphp
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <h1 class="text-xl font-bold text-gray-900">Aturan Peringatan Otomatis</h1>
    <p class="mt-2 text-xs text-gray-500">
        Sistem memeriksa stok setiap jam. Bila sebuah aturan terpenuhi, penerima mendapat notifikasi di dalam aplikasi tanpa perlu mengecek stok manual.
        Satu kejadian yang sama tidak diberitahukan dua kali.
    </p>
    <ul class="mt-2 list-disc pl-5 text-xs text-gray-500">
        <li><b>Stok kritis</b>: stok siap suatu golongan di bawah <i>batas minimum &times; ambang%</i> (100% = tepat di bawah batas minimum). Batas minimum diatur di menu Batas Minimum Stok.</li>
        <li><b>Kantong hampir kedaluwarsa</b>: kantong siap pakai dengan sisa masa simpan kurang dari ambang (hari).</li>
    </ul>
</section>
@if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">{{ $errors->first() }}</div>@endif

<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <h2 class="mb-3 text-sm font-bold">Tambah Aturan</h2>
    <form method="POST" action="{{ route('admin.aturan-peringatan.store') }}" class="flex flex-wrap items-end gap-3 text-xs">
        @csrf
        <div>
            <label class="mb-1 block font-semibold">Jenis</label>
            <select name="jenis" id="jenis" class="{{ $inp }}">
                @foreach (\App\Models\AturanPeringatan::JENIS as $k => $l)<option value="{{ $k }}" @selected(old('jenis') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block font-semibold">Ambang <span id="satuan" class="font-normal text-gray-500"></span></label>
            <input type="number" name="ambang" id="ambang" required value="{{ old('ambang') }}" class="{{ $inp }} w-28">
        </div>
        <div>
            <label class="mb-1 block font-semibold">Penerima</label>
            <select name="penerima_id" class="{{ $inp }}">
                <option value="">Semua Petugas Bank Darah</option>
                @foreach ($petugas as $p)<option value="{{ $p->id }}" @selected((string) old('penerima_id') === (string) $p->id)>{{ $p->name }} ({{ $p->email }})</option>@endforeach
            </select>
        </div>
        <button class="rounded-lg bg-red-600 px-4 py-2 font-semibold text-white hover:bg-red-700">Simpan</button>
    </form>
</section>

<section class="mb-6 rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b bg-gray-50"><tr><th class="p-3">Jenis</th><th class="p-3">Ambang</th><th class="p-3">Penerima</th><th class="p-3"></th></tr></thead>
        <tbody>
        @forelse ($aturan as $a)
            <tr class="border-b align-top last:border-0">
                <td class="p-3 font-semibold">{{ $a->labelJenis() }}</td>
                <td class="p-3">{{ $a->ambang }} <span class="text-gray-500">{{ $a->satuan() }}</span></td>
                <td class="p-3">
                    @if ($a->penerima_id === null)
                        Semua Petugas Bank Darah
                    @else
                        {{ $a->penerima?->name }} @if ($a->penerima?->trashed())<span class="text-[10px] text-red-600">(akun nonaktif)</span>@endif
                    @endif
                </td>
                <td class="p-3">
                    <details><summary class="cursor-pointer font-semibold text-blue-600">Ubah ambang</summary>
                        <form method="POST" action="{{ route('admin.aturan-peringatan.update', $a) }}" class="mt-2 flex flex-wrap items-end gap-2">
                            @csrf @method('PUT')
                            <input type="number" name="ambang" value="{{ $a->ambang }}" min="{{ $rentang[$a->jenis][0] }}" max="{{ $rentang[$a->jenis][1] }}" required class="{{ $inp }} w-24">
                            <button class="rounded bg-gray-800 px-3 py-2 font-semibold text-white">Simpan</button>
                        </form>
                    </details>
                    <form method="POST" action="{{ route('admin.aturan-peringatan.destroy', $a) }}" class="mt-1" onsubmit="return confirm('Hapus aturan ini? Riwayat peringatannya tetap tersimpan.')">@csrf @method('DELETE')<button class="font-semibold text-red-600">Hapus</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-6 text-center text-gray-500">Belum ada aturan. Tanpa aturan, sistem tidak mengirim peringatan stok.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

<section class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <h2 class="p-4 pb-0 text-sm font-bold">Riwayat Peringatan Terpicu</h2>
    <table class="mt-2 w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b bg-gray-50"><tr><th class="p-3">Waktu</th><th class="p-3">Jenis</th><th class="p-3">Peringatan</th><th class="p-3">Penerima</th></tr></thead>
        <tbody>
        @forelse ($riwayat as $r)
            <tr class="border-b align-top last:border-0">
                <td class="p-3 whitespace-nowrap">{{ $r->created_at->format('d-m-Y H:i') }}</td>
                <td class="p-3">{{ $r->labelJenis() }}<div class="text-[10px] text-gray-500">ambang {{ $r->ambang }}@if ($r->aturan_id === null) &middot; aturan sudah dihapus @endif</div></td>
                <td class="p-3"><div class="font-semibold">{{ $r->judul }}</div><div class="text-gray-500">{{ $r->pesan }}</div></td>
                <td class="p-3">{{ $r->jumlah_penerima }} akun</td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-6 text-center text-gray-500">Belum ada peringatan yang terpicu.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $riwayat->links() }}</div>

<script>
    // Rentang dan satuan ambang mengikuti jenis aturan yang dipilih
    const RENTANG = @json($rentang);
    const SATUAN = @json($satuan);
    const jenis = document.getElementById('jenis');
    const ambang = document.getElementById('ambang');
    function sesuaikan() {
        const [min, maks] = RENTANG[jenis.value];
        ambang.min = min; ambang.max = maks;
        ambang.placeholder = jenis.value === 'stok_kritis' ? '100' : '7';
        document.getElementById('satuan').textContent = '(' + SATUAN[jenis.value] + ', ' + min + '–' + maks + ')';
    }
    jenis.addEventListener('change', sesuaikan);
    sesuaikan();
</script>
@endsection
