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
    $stokTersedia = $kandidatFefo->count();
    $stokCukup = $stokTersedia >= $permintaan->jumlah_diminta;
    $bisaAlokasiSebagian = $stokTersedia > 0 && $stokTersedia < $permintaan->jumlah_diminta;
    $jumlahAkanDialokasikan = min($stokTersedia, $permintaan->jumlah_diminta);
@endphp

<div class="max-w-5xl mx-auto space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ $permintaan->nomor_permintaan }}</h1>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $statusBadge[$permintaan->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $permintaan->labelStatus() }}</span>
                @if ($permintaan->isAlokasiSebagian())
                    <span class="rounded-full bg-amber-100 border border-amber-300 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">Alokasi Sebagian ({{ $permintaan->jumlah_dialokasikan }}/{{ $permintaan->jumlah_diminta }})</span>
                @endif
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $urgensiBadge[$permintaan->urgensi] ?? 'bg-gray-100 text-gray-700' }}">{{ $permintaan->labelUrgensi() }}</span>
            </div>
            <p class="mt-1 text-xs text-gray-500">Diajukan oleh {{ $permintaan->pemohon?->name ?? '-' }} ({{ $permintaan->nama_rs }}) pada {{ $permintaan->created_at->format('d-m-Y H:i') }}</p>
        </div>
        <a href="{{ route('admin.permintaan.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700">Kembali ke Daftar</a>
    </div>

    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <h2 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">Informasi Permintaan Rumah Sakit</h2>
        <dl class="grid gap-4 sm:grid-cols-3 text-xs">
            <div><dt class="text-gray-400">Rumah Sakit</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->nama_rs }}</dd></div>
            <div><dt class="text-gray-400">Golongan &amp; Rhesus</dt><dd class="mt-0.5 font-bold text-red-600">{{ $permintaan->golonganLengkap() }}</dd></div>
            <div><dt class="text-gray-400">Komponen</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->labelKomponen() }}</dd></div>
            <div><dt class="text-gray-400">Jumlah Diminta</dt><dd class="mt-0.5 font-bold text-gray-900">{{ $permintaan->jumlah_diminta }} kantong</dd></div>
            <div><dt class="text-gray-400">Nama Pasien</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->nama_pasien ?: '-' }}</dd></div>
            <div><dt class="text-gray-400">Indikasi / Diagnosa</dt><dd class="mt-0.5 font-semibold text-gray-900">{{ $permintaan->diagnosa ?: '-' }}</dd></div>
        </dl>
        @if ($permintaan->catatan_rs)
            <div class="mt-4 rounded-lg bg-gray-50 p-3 text-xs text-gray-700">
                <span class="font-semibold">Catatan RS:</span> {{ $permintaan->catatan_rs }}
            </div>
        @endif
    </section>

    @if ($permintaan->isMenunggu())
        <div class="grid gap-4 lg:grid-cols-3">
            {{-- Panel Kiri & Tengah: Alokasi FEFO --}}
            <section class="lg:col-span-2 rounded-xl border border-gray-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">Alokasi Kantong Darah (Urutan FEFO)</h2>
                        <p class="text-[11px] text-gray-500">Kantong Ready yang cocok diurutkan dari tanggal kedaluwarsa paling dekat.</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold {{ $stokCukup ? 'bg-green-100 text-green-800' : ($bisaAlokasiSebagian ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700') }}">
                        Stok Ready: {{ $stokTersedia }} / {{ $permintaan->jumlah_diminta }} kantong
                    </span>
                </div>

                @if ($stokTersedia === 0)
                    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-800">
                        Stok Ready untuk <b>{{ $permintaan->golonganLengkap() }} {{ strtoupper($permintaan->komponen) }}</b> saat ini kosong (0 kantong). Silakan tolak permintaan ini dengan alasan stok kosong.
                    </div>
                @elseif ($bisaAlokasiSebagian)
                    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                        Stok Ready tersedia <b>{{ $stokTersedia }} dari {{ $permintaan->jumlah_diminta }} kantong</b> yang diminta. Menyetujui permintaan akan melakukan <b>alokasi sebagian ({{ $stokTersedia }} kantong FEFO)</b>, atau Anda dapat menolak permintaan di panel kanan.
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.permintaan.setujui', $permintaan) }}" class="space-y-4">
                    @csrf
                    <div class="flex flex-wrap gap-4 text-xs bg-gray-50 p-3 rounded-lg border border-gray-200">
                        <label class="flex items-center gap-2 cursor-pointer font-semibold text-gray-800">
                            <input type="radio" name="mode" value="otomatis" checked>
                            Otomatis pilih {{ $jumlahAkanDialokasikan }} kantong FEFO teratas{{ $bisaAlokasiSebagian ? ' (alokasi sebagian)' : '' }}
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer font-semibold text-gray-800">
                            <input type="radio" name="mode" value="manual">
                            Pilih manual dari daftar FEFO (maks. {{ $jumlahAkanDialokasikan }} kantong)
                        </label>
                    </div>

                    <div class="overflow-x-auto border rounded-lg">
                        <table class="w-full text-xs">
                            <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 bg-gray-50 border-b">
                                <tr>
                                    <th class="p-3">Pilih</th>
                                    <th class="p-3">Prioritas FEFO</th>
                                    <th class="p-3">Kode Batch</th>
                                    <th class="p-3">Kedaluwarsa</th>
                                    <th class="p-3">Sisa Hari</th>
                                    <th class="p-3">Lokasi</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse ($kandidatFefo as $idx => $k)
                                <tr class="border-b last:border-0 {{ $idx < $permintaan->jumlah_diminta ? 'bg-green-50/40' : '' }}">
                                    <td class="p-3">
                                        <input type="checkbox" name="kantong_ids[]" value="{{ $k->id }}" @checked($idx < $permintaan->jumlah_diminta)>
                                    </td>
                                    <td class="p-3 font-semibold text-gray-600">
                                        #{{ $idx + 1 }}
                                        @if ($idx < $permintaan->jumlah_diminta)
                                            <span class="ml-1 rounded bg-green-100 px-1.5 py-0.5 text-[10px] font-bold text-green-700">Rekomendasi</span>
                                        @endif
                                    </td>
                                    <td class="p-3 font-bold text-gray-900">{{ $k->kode_batch }}</td>
                                    <td class="p-3">{{ $k->tanggal_kedaluwarsa->format('d-m-Y') }}</td>
                                    <td class="p-3 font-semibold {{ $k->sisaHari() <= 7 ? 'text-red-600' : 'text-gray-700' }}">{{ $k->sisaHari() }} hari</td>
                                    <td class="p-3 text-gray-500">{{ $k->lokasi_simpan }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-6 text-center text-gray-500">Tidak ada kantong Ready yang sesuai kriteria permintaan ini.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Pengambilan / PMI (Opsional)</label>
                        <input type="text" name="catatan_pmi" value="{{ old('catatan_pmi') }}" placeholder="Contoh: Siap diambil di loket distribusi UTD PMI dengan coolbox." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs">
                    </div>

                    <button type="submit" @disabled($stokTersedia === 0)
                            class="w-full rounded-lg px-4 py-2.5 text-xs font-semibold text-white {{ $stokTersedia === 0 ? 'bg-gray-300 cursor-not-allowed' : ($bisaAlokasiSebagian ? 'bg-amber-600 hover:bg-amber-700' : 'bg-green-600 hover:bg-green-700') }}">
                        @if ($bisaAlokasiSebagian)
                            Setujui &amp; Alokasikan Sebagian ({{ $stokTersedia }} dari {{ $permintaan->jumlah_diminta }} Kantong FEFO)
                        @else
                            Setujui &amp; Alokasikan {{ $permintaan->jumlah_diminta }} Kantong (FEFO)
                        @endif
                    </button>
                </form>
            </section>

            {{-- Panel Kanan: Tolak Permintaan --}}
            <section class="rounded-xl border border-red-200 bg-white p-5 h-fit">
                <h2 class="text-sm font-bold text-red-700">Tolak Permintaan</h2>
                <p class="mt-1 text-[11px] text-gray-500">Gunakan form ini bila permintaan tidak dapat dipenuhi.</p>

                <form method="POST" action="{{ route('admin.permintaan.tolak', $permintaan) }}" class="mt-4 space-y-3" onsubmit="return confirm('Tolak permintaan {{ $permintaan->nomor_permintaan }}?')">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alasan Penolakan <span class="text-red-600">*</span></label>
                        <textarea name="alasan_penolakan" rows="4" required placeholder="Contoh: Stok komponen TC golongan AB- saat ini kosong di UTD." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">{{ old('alasan_penolakan') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Tambahan (Opsional)</label>
                        <input type="text" name="catatan_pmi" placeholder="Saran koordinasi / jadwal ketersediaan berikutnya" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs">
                    </div>
                    <button type="submit" class="w-full rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-100">Tolak Permintaan</button>
                </form>
            </section>
        </div>
    @elseif ($permintaan->status === 'disetujui')
        <section class="rounded-xl border border-green-200 bg-white p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                <h2 class="text-sm font-bold text-green-800">Hasil Alokasi Kantong Darah (FEFO)</h2>
                <span class="rounded-full bg-green-100 px-2.5 py-0.5 text-[11px] font-semibold text-green-800">
                    {{ $permintaan->jumlah_dialokasikan }} / {{ $permintaan->jumlah_diminta }} kantong dialokasikan
                </span>
            </div>
            <p class="text-xs text-gray-500 mb-3">Disetujui oleh {{ $permintaan->pemroses?->name ?? '-' }} pada {{ $permintaan->diproses_pada?->format('d-m-Y H:i') }}.</p>
            @if ($permintaan->catatan_pmi)
                <p class="mb-3 rounded-lg bg-green-50 p-3 text-xs text-green-900"><span class="font-semibold">Catatan PMI:</span> {{ $permintaan->catatan_pmi }}</p>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="text-left text-[10px] uppercase tracking-wide text-gray-500 border-b">
                        <tr>
                            <th class="p-3">Urutan</th>
                            <th class="p-3">Kode Batch</th>
                            <th class="p-3">Golongan</th>
                            <th class="p-3">Komponen</th>
                            <th class="p-3">Kedaluwarsa</th>
                            <th class="p-3">Status Saat Ini</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($permintaan->alokasi as $idx => $a)
                        <tr class="border-b last:border-0">
                            <td class="p-3 text-gray-400">#{{ $idx + 1 }}</td>
                            <td class="p-3 font-bold text-gray-900">{{ $a->kantong?->kode_batch }}</td>
                            <td class="p-3 font-semibold text-red-600">{{ $a->kantong?->golonganLengkap() }}</td>
                            <td class="p-3">{{ strtoupper((string) $a->kantong?->komponen) }} ({{ $a->kantong?->volume_ml }} ml)</td>
                            <td class="p-3">{{ $a->kantong?->tanggal_kedaluwarsa?->format('d-m-Y') }}</td>
                            <td class="p-3"><span class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-700">{{ \App\Models\KantongDarah::STATUS[$a->kantong?->status] ?? $a->kantong?->status }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Pengelolaan Alokasi: Ganti Kantong & Lepas Alokasi --}}
        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Ubah Alokasi (Ganti Kantong) --}}
            <section class="rounded-xl border border-gray-200 bg-white p-5">
                <h2 class="text-sm font-bold text-gray-900">Ubah Alokasi (Ganti Kantong)</h2>
                <p class="mt-1 text-[11px] text-gray-500">Ganti salah satu kantong teralokasi dengan kantong Ready lain yang sesuai; kantong lama otomatis kembali Ready.</p>

                @if ($kandidatFefo->isNotEmpty() && $permintaan->alokasi->isNotEmpty())
                    <form method="POST" action="{{ route('admin.permintaan.ganti-kantong', $permintaan) }}" class="mt-4 space-y-3">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Kantong Teralokasi Saat Ini</label>
                            <select name="alokasi_id" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs">
                                @foreach ($permintaan->alokasi as $idx => $a)
                                    <option value="{{ $a->id }}">#{{ $idx + 1 }} — {{ $a->kantong?->kode_batch }} (Exp: {{ $a->kantong?->tanggal_kedaluwarsa?->format('d-m-Y') }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Kantong Pengganti (Ready - Urut FEFO)</label>
                            <select name="kantong_baru_id" required class="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs">
                                @foreach ($kandidatFefo as $k)
                                    <option value="{{ $k->id }}">{{ $k->kode_batch }} — Exp: {{ $k->tanggal_kedaluwarsa->format('d-m-Y') }} ({{ $k->sisaHari() }} hari) • {{ $k->lokasi_simpan }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Perubahan (Opsional)</label>
                            <input type="text" name="catatan" placeholder="Contoh: Penggantian kemasan fisik kantong." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs">
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-gray-800 px-4 py-2 text-xs font-semibold text-white hover:bg-gray-900">Ganti Kantong Alokasi</button>
                    </form>
                @else
                    <p class="mt-4 rounded-lg bg-gray-50 p-3 text-xs text-gray-500">Tidak ada stok Ready lain dengan golongan dan komponen yang sama untuk penggantian kantong.</p>
                @endif
            </section>

            {{-- Pelepasan Alokasi --}}
            <section class="rounded-xl border border-amber-200 bg-white p-5 h-fit">
                <h2 class="text-sm font-bold text-amber-900">Pelepasan Alokasi</h2>
                <p class="mt-1 text-[11px] text-gray-500">Melepas seluruh kantong yang telah dialokasikan agar kembali berstatus <b>Ready</b> dan mengembalikan permintaan ke antrean <b>Menunggu Verifikasi</b>.</p>

                <form method="POST" action="{{ route('admin.permintaan.lepas-alokasi', $permintaan) }}" class="mt-4 space-y-3" onsubmit="return confirm('Lepas seluruh alokasi pada {{ $permintaan->nomor_permintaan }} dan kembalikan kantong ke Ready?')">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alasan Pelepasan (Opsional)</label>
                        <input type="text" name="alasan" placeholder="Contoh: Jadwal tindakan pasien ditunda oleh RS." class="w-full rounded-lg border border-gray-200 px-3 py-2 text-xs">
                    </div>
                    <button type="submit" class="w-full rounded-lg border border-amber-400 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100">Lepas Alokasi &amp; Kembalikan Kantong ke Ready</button>
                </form>
            </section>
        </div>
    @elseif ($permintaan->status === 'ditolak')
        <section class="rounded-xl border border-red-200 bg-red-50 p-5 text-xs text-red-800">
            <h2 class="font-bold text-red-900">Permintaan Ditolak</h2>
            <p class="mt-2"><span class="font-semibold">Alasan Penolakan:</span> {{ $permintaan->alasan_penolakan }}</p>
            @if ($permintaan->catatan_pmi)
                <p class="mt-1"><span class="font-semibold">Catatan PMI:</span> {{ $permintaan->catatan_pmi }}</p>
            @endif
            <p class="mt-2 text-[11px] text-red-700">Diproses oleh {{ $permintaan->pemroses?->name ?? '-' }} pada {{ $permintaan->diproses_pada?->format('d-m-Y H:i') }}</p>
        </section>
    @endif
</div>
@endsection
