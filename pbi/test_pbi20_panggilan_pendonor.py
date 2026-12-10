"""PBI-20: Petugas Bank Darah mengirim panggilan kepada pendonor yang sesuai (DARAH-123: uji create, read, update, delete).

Syarat: aplikasi berjalan (php artisan serve) dengan data DemoSeeder; berkas ini disimpan satu folder dengan helpers.py dan conftest.py.
Tiap tes mengirim panggilannya sendiri ke satu pendonor, lalu menariknya kembali di akhir (finally),
sehingga pendonor yang sama bisa dipakai lagi dan tes aman dijalankan berulang.

P20-01 Create   : kirim panggilan valid, muncul di riwayat berstatus "Menunggu Respons"
P20-02 Read     : filter status pada riwayat menyaring panggilan
P20-03 Update   : ubah pesan panggilan yang belum dijawab
P20-04 Delete   : tarik panggilan, status menjadi "Ditarik"
P20-05 Validasi : pesan panggilan kosong ditolak
"""
import pytest
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait

from helpers import WAIT, baris, buka, klik, masuk, pilih, sukses, terima_dialog, tombol, unik

GOLONGAN = ["O", "A", "B", "AB"]
RHESUS = ["neg", "pos"]
KOTAK_KANDIDAT = "input[name='pendonor_ids[]']"
# Textarea pesan pada form kirim berada di luar tabel; textarea di dalam <tr> milik form ubah pesan.
TEXTAREA_KIRIM = "//textarea[@name='pesan'][not(ancestor::tr)]"

# Hanya pendonor pertama yang dicentang supaya satu tes hanya mengirim satu panggilan.
JS_PILIH_SATU = (
    "const k = [...document.querySelectorAll(\"input[name='pendonor_ids[]']\")];"
    "k.forEach((c, i) => c.checked = (i === 0));"
    "return k[0].closest('label').querySelector('span.font-semibold').innerText;"
)


@pytest.fixture
def admin(driver):
    masuk(driver, "admin_pmi")
    return driver


def cari_kandidat(driver):
    """Buka halaman panggilan untuk golongan/rhesus pertama yang punya pendonor layak (semua kota). Kembalikan (golongan, rhesus)."""
    for g in GOLONGAN:
        for r in RHESUS:
            buka(driver, f"/admin/panggilan?golongan={g}&rhesus={r}&kota=")
            if driver.find_elements(By.CSS_SELECTOR, KOTAK_KANDIDAT):
                return g, r
    pytest.skip("Tidak ada pendonor layak dan belum dipanggil. Jalankan: php artisan migrate:fresh --seed")


def kirim_satu_panggilan(driver):
    """Kirim satu panggilan ke satu pendonor. Kembalikan (penanda_unik_di_pesan, nama_pendonor)."""
    cari_kandidat(driver)
    nama = driver.execute_script(JS_PILIH_SATU)
    penanda = unik("UJI")
    isian = driver.find_element(By.XPATH, TEXTAREA_KIRIM)
    isian.clear()
    isian.send_keys(f"{penanda} stok darah menipis, mohon kesediaan Anda mendonor.")
    tombol(driver, "Kirim Panggilan")
    assert "1 panggilan terkirim" in sukses(driver)
    return penanda, nama


def tarik_bila_perlu(driver, penanda):
    """Pembersih data uji: tarik panggilan bila masih berstatus Menunggu Respons."""
    try:
        baris_uji = baris(driver, penanda)
    except TimeoutException:
        return
    tombol_tarik = baris_uji.find_elements(By.XPATH, ".//button[normalize-space()='Tarik']")
    if tombol_tarik:
        klik(driver, tombol_tarik[0])
        terima_dialog(driver)
        sukses(driver)


def tunggu_url(driver, potongan):
    WebDriverWait(driver, WAIT).until(lambda d: potongan in d.current_url)


# ---------- P20-01 Create

def test_p20_01_kirim_panggilan_valid_muncul_di_riwayat(admin):
    penanda, nama = kirim_satu_panggilan(admin)
    try:
        isi_baris = baris(admin, penanda).text
        assert nama in isi_baris
        assert "Menunggu Respons" in isi_baris
    finally:
        tarik_bila_perlu(admin, penanda)


# ---------- P20-02 Read

def test_p20_02_filter_status_menyaring_riwayat(admin):
    penanda, _ = kirim_satu_panggilan(admin)
    try:
        pilih(admin, "status", "terkirim")
        tunggu_url(admin, "status=terkirim")
        baris(admin, penanda)  # panggilan berstatus Menunggu Respons tetap tampil

        pilih(admin, "status", "ditarik")
        tunggu_url(admin, "status=ditarik")
        assert penanda not in admin.find_element(By.TAG_NAME, "body").text
    finally:
        buka(admin, "/admin/panggilan")
        tarik_bila_perlu(admin, penanda)


# ---------- P20-03 Update

def test_p20_03_ubah_pesan_panggilan(admin):
    penanda, _ = kirim_satu_panggilan(admin)
    penanda_baru = unik("UBAH")
    try:
        baris_uji = baris(admin, penanda)
        klik(admin, baris_uji.find_element(By.XPATH, ".//summary[normalize-space()='Ubah']"))
        isian = baris_uji.find_element(By.XPATH, ".//textarea[@name='pesan']")
        WebDriverWait(admin, WAIT).until(lambda d: isian.is_displayed())
        isian.clear()
        isian.send_keys(f"{penanda_baru} pesan panggilan sudah diperbarui.")
        klik(admin, baris_uji.find_element(By.XPATH, ".//button[normalize-space()='Simpan']"))

        assert "Pesan panggilan diubah" in sukses(admin)
        baris_baru = baris(admin, penanda_baru)
        assert "Menunggu Respons" in baris_baru.text  # status tetap, hanya pesan yang berubah
        assert penanda not in admin.find_element(By.TAG_NAME, "body").text
    finally:
        tarik_bila_perlu(admin, penanda_baru)


# ---------- P20-04 Delete

def test_p20_04_tarik_panggilan(admin):
    penanda, _ = kirim_satu_panggilan(admin)
    baris_uji = baris(admin, penanda)
    klik(admin, baris_uji.find_element(By.XPATH, ".//button[normalize-space()='Tarik']"))
    terima_dialog(admin)

    assert "Panggilan ditarik" in sukses(admin)
    baris_baru = baris(admin, penanda)
    assert "Ditarik" in baris_baru.text
    assert not baris_baru.find_elements(By.XPATH, ".//button[normalize-space()='Tarik']")  # tombol aksi hilang
    assert not baris_baru.find_elements(By.XPATH, ".//summary[normalize-space()='Ubah']")


# ---------- P20-05 Validasi

def test_p20_05_pesan_kosong_ditolak(admin):
    cari_kandidat(admin)
    isian = admin.find_element(By.XPATH, TEXTAREA_KIRIM)
    isian.clear()
    tombol(admin, "Kirim Panggilan")

    assert admin.execute_script("return arguments[0].validity.valueMissing", isian)  # form tidak terkirim
    assert "panggilan terkirim" not in admin.find_element(By.TAG_NAME, "body").text
    assert "/admin/panggilan" in admin.current_url
