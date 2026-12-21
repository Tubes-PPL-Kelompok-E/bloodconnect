"""PBI-19: Admin RS mengonfirmasi penerimaan darah agar PMI mengetahui darah sudah diterima (DARAH-158: uji create, read, update, delete).

Syarat: aplikasi berjalan (php artisan serve) dengan data DemoSeeder; berkas ini satu folder dengan helpers.py dan conftest.py.
Data uji (permintaan berstatus Dalam Perjalanan atau Diterima, beserta satu kantong) dibuat langsung ke PostgreSQL oleh
fixture, karena halaman validasi Admin PMI belum tersedia di main, dan dihapus lagi setelah tiap tes. Jadi tes aman
dijalankan berulang. Bila kredensial basis data berbeda dari bawaan (postgres/root, database bloodconnect, 127.0.0.1:5432),
atur DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD (PowerShell: $env:DB_PASSWORD="..." ).

P19-01 Create   : konfirmasi "kantong sesuai" mengubah permintaan menjadi Diterima dan kantong Terpakai
P19-02 Create   : konfirmasi bermasalah wajib catatan; bila diisi, status tetap Dalam Perjalanan
P19-03 Read     : riwayat penerimaan menampilkan permintaan yang sudah diterima
P19-04 Update   : ubah catatan kondisi kantong pada permintaan yang diterima
P19-05 Delete   : batalkan konfirmasi yang salah, status kembali Dalam Perjalanan dan kantong Reserved
"""
import os
from datetime import datetime

import psycopg2
import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

from helpers import AKUN, WAIT, baris, buka, galat, masuk, radio, sukses, teks_halaman, terima_dialog, tombol, unik

FLASH_PERINGATAN = "main > div.bg-amber-50.border"


# ---------- akses basis data untuk data uji

def sql(perintah, params=(), hasil=False):
    koneksi = psycopg2.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"), port=os.getenv("DB_PORT", "5432"),
        dbname=os.getenv("DB_DATABASE", "bloodconnect"), user=os.getenv("DB_USERNAME", "postgres"),
        password=os.getenv("DB_PASSWORD", "root"),
    )
    try:
        with koneksi.cursor() as kursor:
            kursor.execute(perintah, params)
            isi = kursor.fetchall() if hasil else None
        koneksi.commit()
        return isi
    finally:
        koneksi.close()


def id_rumah_sakit():
    isi = sql(
        "select i.id from instansi i join users u on u.instansi = i.nama "
        "where u.email = %s and i.tipe = 'rumah_sakit'", (AKUN["petugas_rs"],), hasil=True,
    )
    assert isi, "Rumah sakit milik akun petugas.rs tidak ditemukan. Jalankan: php artisan migrate:fresh --seed"
    return isi[0][0]


def siapkan_permintaan(status):
    """Buat satu permintaan milik RS petugas.rs beserta satu kantong yang dialokasikan."""
    kode = unik("REQ-T19-")
    diterima = status == "diterima"
    kantong_id = sql(
        "insert into kantong_darah (kode_batch, tanggal_donor, volume_ml, komponen, golongan, rhesus, "
        "tanggal_kedaluwarsa, status, lokasi_simpan, created_at, updated_at) "
        "values (%s, current_date - 5, 350, 'prc', 'O', 'pos', current_date + 30, %s, %s, now(), now()) returning id",
        (unik("BATCH-T19-"), "terpakai" if diterima else "reserved",
         f"Terpakai {kode}" if diterima else f"Dialokasikan {kode}"), hasil=True,
    )[0][0]
    permintaan_id = sql(
        "insert into permintaan_darah (kode, instansi_id, nama_pasien, no_rm, golongan, rhesus, komponen, jumlah, status, "
        "diajukan_pada, kurir_nama, kurir_kendaraan, berangkat_pada, estimasi_tiba_pada, jumlah_dialokasi, selesai_pada, "
        "created_at, updated_at) values (%s, %s, 'Pasien Uji', '000T19', 'O', 'pos', 'prc', 1, %s, now(), 'Kurir Uji', "
        "'B 1234 UJI', now(), now() + interval '1 hour', 1, %s, now(), now()) returning id",
        (kode, id_rumah_sakit(), status, datetime.now() if diterima else None), hasil=True,
    )[0][0]
    sql("insert into permintaan_kantong (permintaan_id, kantong_id, created_at, updated_at) values (%s, %s, now(), now())",
        (permintaan_id, kantong_id))
    return {"id": permintaan_id, "kode": kode, "kantong_id": kantong_id}


def bersihkan_permintaan(data):
    sql("delete from permintaan_kantong where permintaan_id = %s", (data["id"],))
    sql("delete from permintaan_darah where id = %s", (data["id"],))
    sql("delete from kantong_darah where id = %s", (data["kantong_id"],))


def status_permintaan(data):
    return sql("select status from permintaan_darah where id = %s", (data["id"],), hasil=True)[0][0]


def status_kantong(data):
    return sql("select status from kantong_darah where id = %s", (data["kantong_id"],), hasil=True)[0][0]


@pytest.fixture
def dalam_perjalanan():
    data = siapkan_permintaan("dalam_perjalanan")
    yield data
    bersihkan_permintaan(data)


@pytest.fixture
def diterima():
    data = siapkan_permintaan("diterima")
    yield data
    bersihkan_permintaan(data)


@pytest.fixture
def petugas_rs(driver):
    masuk(driver, "petugas_rs")
    return driver


def peringatan(driver):
    return WebDriverWait(driver, WAIT).until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, FLASH_PERINGATAN))
    ).text


def buka_permintaan(driver, data):
    buka(driver, f"/rs/permintaan/{data['id']}")


# ---------- P19-01 Create: konfirmasi diterima

def test_p19_01_konfirmasi_kantong_sesuai_menyelesaikan_permintaan(petugas_rs, dalam_perjalanan):
    buka_permintaan(petugas_rs, dalam_perjalanan)
    radio(petugas_rs, "kondisi", "baik")
    tombol(petugas_rs, "Kirim Konfirmasi")

    assert "dikonfirmasi" in sukses(petugas_rs)
    assert status_permintaan(dalam_perjalanan) == "diterima"
    assert status_kantong(dalam_perjalanan) == "terpakai"  # kantong ikut berubah dalam satu transaksi


# ---------- P19-02 Create: konfirmasi bermasalah

def test_p19_02_konfirmasi_bermasalah_wajib_catatan_dan_status_tetap(petugas_rs, dalam_perjalanan):
    buka_permintaan(petugas_rs, dalam_perjalanan)
    radio(petugas_rs, "kondisi", "bermasalah")
    tombol(petugas_rs, "Kirim Konfirmasi")
    assert "Catatan wajib diisi" in galat(petugas_rs)  # tanpa catatan ditolak
    assert status_permintaan(dalam_perjalanan) == "dalam_perjalanan"

    radio(petugas_rs, "kondisi", "bermasalah")
    petugas_rs.find_element(By.NAME, "catatan").send_keys("Kantong bocor saat tiba")
    tombol(petugas_rs, "Kirim Konfirmasi")

    assert "Laporan dikirim" in peringatan(petugas_rs)
    assert status_permintaan(dalam_perjalanan) == "dalam_perjalanan"  # pengiriman belum selesai
    assert status_kantong(dalam_perjalanan) == "reserved"


# ---------- P19-03 Read: riwayat penerimaan

def test_p19_03_riwayat_penerimaan_menampilkan_permintaan_diterima(petugas_rs, diterima):
    buka(petugas_rs, "/rs/penerimaan")
    isi_baris = baris(petugas_rs, diterima["kode"]).text

    assert "Pasien Uji" in isi_baris
    assert "O (+)" in isi_baris


# ---------- P19-04 Update: ubah catatan kondisi

def test_p19_04_ubah_catatan_kondisi_kantong(petugas_rs, diterima):
    catatan = f"Kantong utuh {unik('C')}"
    buka_permintaan(petugas_rs, diterima)
    isian = petugas_rs.find_element(By.CSS_SELECTOR, "textarea[name='catatan']")
    isian.clear()
    isian.send_keys(catatan)
    tombol(petugas_rs, "Simpan Catatan")

    assert "diperbarui" in sukses(petugas_rs)
    assert petugas_rs.find_element(By.CSS_SELECTOR, "textarea[name='catatan']").get_attribute("value") == catatan
    buka(petugas_rs, "/rs/penerimaan")
    assert catatan in baris(petugas_rs, diterima["kode"]).text  # catatan juga tampil di riwayat


# ---------- P19-05 Delete: batalkan konfirmasi yang salah

def test_p19_05_batalkan_konfirmasi_mengembalikan_status_dan_kantong(petugas_rs, diterima):
    buka_permintaan(petugas_rs, diterima)
    tombol(petugas_rs, "Batalkan Konfirmasi")
    terima_dialog(petugas_rs)

    assert "dibatalkan" in sukses(petugas_rs)
    teks_halaman(petugas_rs, "Pelacakan Pengiriman")  # kembali ke tampilan Dalam Perjalanan
    assert status_permintaan(diterima) == "dalam_perjalanan"
    assert status_kantong(diterima) == "reserved"
