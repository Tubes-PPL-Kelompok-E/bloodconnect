# PBI-15 — Persetujuan Permintaan dan Alokasi FEFO

## Fitur yang ditambahkan
- Petugas Bank Darah (`admin_pmi`) dapat melihat permintaan RS, menyetujui, menolak, mengganti kantong, melepas satu/seluruh alokasi, dan menghapus permintaan.
- Persetujuan dan alokasi dilakukan dalam satu `DB::transaction()`.
- Pemilihan kantong menerapkan FEFO: status `ready`, golongan/rhesus/komponen sesuai, belum kedaluwarsa, diurutkan `tanggal_kedaluwarsa` paling awal.
- Kantong terpilih berubah menjadi `reserved`; detailnya dicatat pada `detail_alokasi_darah`.
- Jika stok tidak cukup, permintaan tetap `disetujui` dan `volume_dialokasikan` mencatat jumlah yang berhasil dipenuhi (alokasi parsial).
- Penolakan mewajibkan alasan minimal 5 karakter.
- Penggantian kantong mengembalikan kantong lama ke `ready` dan mengubah kantong baru menjadi `reserved` dalam transaksi yang sama.
- Pelepasan alokasi menghapus detail alokasi dan mengembalikan kantong ke `ready`. Pelepasan semua juga mengembalikan permintaan ke `menunggu`.
- Unique index `detail_alokasi_darah.kantong_id` menjadi proteksi database agar satu kantong tidak dapat dialokasikan pada dua permintaan.
- Keputusan persetujuan/penolakan, perubahan, pelepasan, dan penghapusan dicatat di `log_transaksi`. RS menerima notifikasi aplikasi.
- Petugas RS hanya dapat membaca permintaan milik instansinya.

## Cara menjalankan
1. Pastikan `.env` sudah menunjuk database proyek yang benar.
2. Jalankan `php artisan migrate`.
3. Login sebagai Petugas Bank Darah (role `admin_pmi`). Menu **Permintaan RS** akan muncul.
4. Buka permintaan, lalu pilih Setujui atau Tolak. Untuk penolakan, alasan wajib diisi.
5. Pada permintaan yang disetujui, detail kantong dapat diganti atau dilepas.
6. Login sebagai Petugas RS (role `petugas_rs`) untuk melihat status melalui menu **Permintaan Darah**.

## Pengujian otomatis
Jalankan `php artisan test --filter=Pbi15AlokasiFefoTest`.

Test mencakup urutan FEFO, stok tidak mencukupi, pencegahan alokasi ganda, penggantian kantong, pelepasan alokasi, validasi alasan penolakan, notifikasi, dan log transaksi.

## Catatan model data
Tabel `permintaan_darah` menyimpan header permintaan dan status persetujuan. Tabel `detail_alokasi_darah` menyimpan relasi kantong-permintaan beserta volume yang dipenuhi. Kantong darah fisik selalu di-reserve sebagai satu unit; `volume_dialokasikan` pada detail menunjukkan jumlah volume yang dihitung memenuhi permintaan.
