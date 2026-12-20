@extends('layouts.app')
@section('content')
<section class="mb-4 rounded-xl border border-gray-200 bg-white p-5">
    <h1 class="text-xl font-bold text-gray-900">Riwayat Penerimaan Darah</h1>
    <p class="mt-1 text-xs text-gray-500">{{ $rs?->nama ?? 'Rumah sakit belum terhubung' }} • permintaan yang sudah dikonfirmasi diterima</p>
</section>

<section class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b bg-gray-50">
            <tr><th class="p-3">Diterima</th><th class="p-3">Kode</th><th class="p-3">Pasien</th><th class="p-3">Golongan</th><th class="p-3">Komponen</th><th class="p-3">Jumlah</th><th class="p-3">Kantong</th><th class="p-3">Catatan kondisi</th></tr>
        </thead>
        <tbody>
        @forelse ($permintaan as $p)
            <tr class="border-b last:border-0">
                <td class="p-3 text-gray-500">{{ $p->selesai_pada?->format('d M Y H:i') ?? '-' }}</td>
                <td class="p-3 font-semibold"><a href="{{ route('rs.permintaan.show', $p) }}" class="text-red-600 hover:underline">{{ $p->kode }}</a></td>
                <td class="p-3">{{ $p->nama_pasien }}</td>
                <td class="p-3 font-bold text-red-600">{{ $p->golonganLengkap() }}</td>
                <td class="p-3">{{ strtoupper($p->komponen) }}</td>
                <td class="p-3">{{ $p->jumlah }}</td>
                <td class="p-3 text-gray-500">{{ $p->kantong->pluck('kode_batch')->implode(', ') ?: '-' }}</td>
                <td class="p-3 text-gray-600">{{ $p->catatan_penerimaan ?: '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="p-6 text-center text-gray-500">Belum ada penerimaan darah yang dikonfirmasi.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $permintaan->links() }}</div>
@endsection