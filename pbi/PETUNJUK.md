# Tes Selenium per PBI: BloodConnect Sprint 1

## Persiapan (sekali saja)
1. Aplikasi jalan: `php artisan migrate:fresh --seed` lalu `php artisan serve` (alamat bawaan http://127.0.0.1:8000).
2. Salin SEMUA berkas `.py` ke satu folder, termasuk `helpers.py` dan `conftest.py` (tes PBI mengimpor dari keduanya).
3. Pasang paket: `pip install -r requirements.txt` (Chrome harus terpasang; Selenium 4 mengurus chromedriver).
4. Perbaiki satu ejaan di aplikasi, wajib agar tes PBI-08 (P08-01) lulus: buka `resources/views/admin/stok.blade.php`,
   cari `KADALUWARSA` dan ganti menjadi `KEDALUWARSA` (lencana di daftar stok salah eja).

Tidak perlu mengubah tampilan lain: tes memakai selektor struktur (`form button:not([type='button'])`, `main > div.bg-green-50`),
bukan atribut `data-testid`.

## Menjalankan
- Semua: `pytest -v`
- Satu PBI: `pytest test_pbi03_kantong.py -v`
- Alamat lain: PowerShell `$env:BASE_URL="http://localhost:8000"; pytest -v`
- Laporan HTML opsional: `pip install pytest-html` lalu `pytest --html=laporan.html --self-contained-html`

## Peta PBI ke berkas
| PBI | Berkas | Jumlah tes |
|---|---|---|
| PBI-01 Akun dan autentikasi | `test_login.py` (login, versi modul praktikum), `test_pbi01_akun.py` (registrasi, hak akses, kelola akun) | 5 + 6 |
| PBI-02 Instansi | `test_pbi02_instansi.py` | 5 |
| PBI-03 Kantong darah | `test_pbi03_kantong.py` | 5 |
| PBI-04 Lokasi penyimpanan | `test_pbi04_lokasi.py` | 4 |
| PBI-05 Pendonor | `test_pbi05_pendonor.py` | 5 |
| PBI-06 Pemeriksaan dan kelayakan | `test_pbi06_pemeriksaan.py` | 4 |
| PBI-07 Uji saring | `test_pbi07_uji_saring.py` | 4 |
| PBI-08 Kedaluwarsa dan pemusnahan | `test_pbi08_kedaluwarsa.py` | 3 |
| PBI-09 Riwayat donasi | `test_pbi09_riwayat.py` | 4 |
| PBI-10 Kegiatan donor | `test_pbi10_kegiatan.py` | 4 |
| PBI-11 Batas minimum dan dashboard | `test_pbi11_batas_minimum.py` | 5 |
| PBI-12 Pendaftaran kegiatan | `test_pbi12_pendaftaran_kegiatan.py` | 5 |

Total 59 tes. Data dibuat dengan akhiran acak sehingga bisa dijalankan berulang tanpa `migrate:fresh`.
Dua catatan: tes PBI-08 menyisipkan satu kantong kedaluwarsa langsung ke PostgreSQL (form menolak kantong yang sudah
lewat masa simpan). Bila kredensial basis data berbeda dari bawaan (postgres/root, database bloodconnect, 127.0.0.1:5432),
atur `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Tes batas minimum mengembalikan nilai awal setelah selesai.

## Catatan teknis
- `helpers.py`: login, isi form, tunggu elemen. Tidak ada `time.sleep`; semua pakai `WebDriverWait`.
- Bila login otomatis gagal, pesan error menyebut akun dan halaman; bila aplikasi belum jalan, pytest berhenti dengan pesan jelas.
- Halaman input kantong mengecek kode batch lewat AJAX; `pantau_ajax`/`tunggu_ajax` menunggu pengecekan selesai
  supaya form tidak terkirim saat sesi sedang ditimpa (tanpa itu pesan sukses kadang hilang).
- `klik()` membuang pesan flash halaman lama sebelum mengklik, supaya `sukses()`/`galat()` tidak membaca pesan dari halaman sebelumnya.
- Daftar yang dipaginasi (instansi, pendonor, stok) dicari lewat kata kunci, bukan dengan berharap data baru ada di halaman pertama.
- Server tanpa layar: set `HEADLESS=1`.

## Temuan saat menyusun tes (hasil harapan tidak diubah agar tes lulus)
0. Lencana di daftar stok tertulis "KADALUWARSA" (salah eja). Sudah diperbaiki di `admin/stok.blade.php`; tes PBI-08 mengharapkan "KEDALUWARSA".
1. Pesan validasi sandi di registrasi ("must contain at least one number") masih berbahasa Inggris, sedangkan pesan lain berbahasa Indonesia.
2. Di halaman input kantong, bila pengecekan AJAX masih berjalan saat form dikirim, pesan sukses (flash) bisa hilang karena sesi
   ditimpa permintaan yang berjalan bersamaan. Data tetap tersimpan. Gejala ini jarang muncul bagi pengguna manusia.

## Cara mendokumentasikan per PBI
Jalankan `pytest berkas_pbi.py -v`, tangkap layar hasil (atau laporan HTML), lalu isikan tabel: ID tes, skenario, data uji,
hasil harapan, hasil aktual, status. Nama fungsi tes sudah menggambarkan skenarionya.
