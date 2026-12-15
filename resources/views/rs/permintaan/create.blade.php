@extends('layouts.app')
@section('content')
<div class="max-w-3xl mx-auto">
    <div class="mb-4 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Ajukan Permintaan Darah</h1>
            <p class="mt-1 text-xs text-gray-500">Formulir kebutuhan darah rumah sakit ke UTD PMI (alokasi otomatis memakai prinsip FEFO).</p>
        </div>
        <a href="{{ route('petugas.permintaan.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700">Kembali</a>
    </div>

    <form method="POST" action="{{ route('petugas.permintaan.store') }}" class="rounded-xl border border-gray-200 bg-white p-6 space-y-5">
        @csrf

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Rumah Sakit Pemohon</label>
            @if ($rs)
                <input type="text" value="{{ $rs->nama }} ({{ $rs->kode }})" disabled class="w-full rounded-lg border border-gray-200 bg-gray-100 px-3 py-2 text-xs text-gray-700 font-semibold">
            @else
                <input type="text" name="nama_rs" value="{{ old('nama_rs', auth()->user()->instansi) }}" required placeholder="Contoh: RSUP Dr. Cipto Mangunkusumo" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Golongan Darah <span class="text-red-600">*</span></label>
                <select name="golongan" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
                    @foreach (\App\Models\PermintaanDarah::GOLONGAN as $g)
                        <option value="{{ $g }}" @selected(old('golongan') === $g)>Golongan {{ $g }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Rhesus <span class="text-red-600">*</span></label>
                <select name="rhesus" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
                    <option value="pos" @selected(old('rhesus', 'pos') === 'pos')>Positif (+)</option>
                    <option value="neg" @selected(old('rhesus') === 'neg')>Negatif (-)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Komponen Darah <span class="text-red-600">*</span></label>
                <select name="komponen" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
                    @foreach (\App\Models\PermintaanDarah::KOMPONEN as $k => $label)
                        <option value="{{ $k }}" @selected(old('komponen', 'prc') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Jumlah Kantong Diminta <span class="text-red-600">*</span></label>
                <input type="number" name="jumlah_diminta" value="{{ old('jumlah_diminta', 1) }}" min="1" max="100" required class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Tingkat Urgensi <span class="text-red-600">*</span></label>
                <select name="urgensi" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
                    @foreach (\App\Models\PermintaanDarah::URGENSI as $u => $label)
                        <option value="{{ $u }}" @selected(old('urgensi', 'normal') === $u)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Nama / Inisial Pasien (Opsional)</label>
                <input type="text" name="nama_pasien" value="{{ old('nama_pasien') }}" placeholder="Contoh: Tn. Ahmad S." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Indikasi / Diagnosa (Opsional)</label>
                <input type="text" name="diagnosa" value="{{ old('diagnosa') }}" placeholder="Contoh: Operasi Bedah Mayor / Anemia Berat" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Tambahan ke UTD PMI (Opsional)</label>
            <textarea name="catatan_rs" rows="3" placeholder="Informasi jadwal tindakan, kebutuhan pengambilan kurir RS, dsb." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">{{ old('catatan_rs') }}</textarea>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t">
            <a href="{{ route('petugas.permintaan.index') }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-semibold text-gray-700">Batal</a>
            <button type="submit" class="rounded-lg bg-red-600 px-5 py-2 text-xs font-semibold text-white hover:bg-red-700">Kirim Permintaan Darah</button>
        </div>
    </form>
</div>
@endsection
