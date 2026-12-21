"""PBI-16 Aturan peringatan otomatis: stok kritis dan FEFO Alert lewat perintah terjadwal."""

import os
import re
import pathlib
import subprocess
import uuid
from datetime import date, timedelta
from urllib.parse import urlparse

import pytest
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select, WebDriverWait

BASE_URL = os.getenv("BASE_URL", "http://127.0.0.1:8000")
TIMEOUT = 10

# Kotak pesan pada layout aplikasi (hijau = sukses, merah = kesalahan, kuning = peringatan)
KOTAK_ERROR = (By.CSS_SELECTOR, "div.bg-red-50.border-red-200")
KOTAK_SUKSES = (By.CSS_SELECTOR, "div.bg-green-50.border-green-200")
KOTAK_PERINGATAN = (By.CSS_SELECTOR, "div.bg-amber-50.border-amber-300")
# Kotak pesan milik layout berada langsung di bawah <main>; kartu lain (mis. notifikasi belum dibaca) tidak ikut dibuang
SEMUA_KOTAK = ("main > div.bg-red-50.border-red-200, main > div.bg-green-50.border-green-200, "
               "main > div.bg-amber-50.border-amber-300, form > div.bg-red-50.border-red-200")

# Akun uji dari database/seeders/UserSeeder.php
AKUN = {
    "admin_pmi": "admin.pmi@bloodconnect.id",
    "petugas_rs": "petugas.rs@bloodconnect.id",   # Admin RS pada RSUD Jakarta
    "pendonor": "pendonor@bloodconnect.id",       # terhubung ke "Pendonor Contoh" (DemoSeeder)
    "pendonor2": "pendonor2@bloodconnect.id",     # terhubung ke "Siti Rahmawati" (belum layak donor)
}
PASSWORD_BENAR = "password123"


def buat_driver():
    options = webdriver.ChromeOptions()
    if os.getenv("HEADLESS") == "1":
        options.add_argument("--headless=new")
        options.add_argument("--no-sandbox")
    d = webdriver.Chrome(options=options)
    d.maximize_window()
    return d


@pytest.fixture
def driver():
    d = buat_driver()
    yield d
    d.quit()


def buka(driver, url):
    driver.get(BASE_URL + url)


def path_sekarang(driver):
    return urlparse(driver.current_url).path


def uniq(awal=""):
    return f"{awal}{uuid.uuid4().hex[:8]}"


def hari(selisih=0):
    """Tanggal ISO hari ini ditambah selisih hari."""
    return (date.today() + timedelta(days=selisih)).isoformat()


def teks(driver):
    return driver.find_element(By.TAG_NAME, "body").text


def tunggu_teks(driver, kata):
    WebDriverWait(driver, TIMEOUT).until(EC.text_to_be_present_in_element((By.TAG_NAME, "body"), kata))
    return teks(driver)


def bersihkan_pesan(driver):
    """Buang kotak pesan halaman lama agar yang terbaca hanya pesan dari halaman hasil klik."""
    driver.execute_script("document.querySelectorAll(arguments[0]).forEach(e => e.remove());", SEMUA_KOTAK)


def klik_el(driver, el):
    driver.execute_script("arguments[0].scrollIntoView({block:'center'});", el)
    WebDriverWait(driver, TIMEOUT).until(EC.element_to_be_clickable(el))
    bersihkan_pesan(driver)
    el.click()


def klik(driver, by, selector):
    el = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located((by, selector)))
    klik_el(driver, el)


def isi(driver, name, nilai):
    """Isi field; nilai kosong ('' atau None) berarti field dikosongkan."""
    el = WebDriverWait(driver, TIMEOUT).until(
        EC.presence_of_element_located((By.CSS_SELECTOR, f"[name='{name}']")))
    el.clear()
    if nilai is not None and str(nilai) != "":
        el.send_keys(str(nilai))


def isi_js(driver, name, nilai):
    """Untuk input date/time agar tidak bergantung pada locale browser."""
    el = driver.find_element(By.CSS_SELECTOR, f"[name='{name}']")
    driver.execute_script(
        "arguments[0].value = arguments[1];"
        "arguments[0].dispatchEvent(new Event('input', {bubbles:true}));"
        "arguments[0].dispatchEvent(new Event('change', {bubbles:true}));", el, str(nilai))


def pilih(driver, name, value):
    Select(driver.find_element(By.CSS_SELECTOR, f"select[name='{name}']")).select_by_value(value)


def radio(driver, name, value):
    """Radio disembunyikan (sr-only) pada sebagian form, jadi diklik lewat JS."""
    driver.execute_script(
        "document.querySelector(\"input[name='%s'][value='%s']\").click();" % (name, value))


def setuju_dialog(driver):
    WebDriverWait(driver, TIMEOUT).until(EC.alert_is_present()).accept()


def login(driver, role):
    """Masuk lewat halaman login dengan akun seeder sesuai peran (sesi sebelumnya dibersihkan)."""
    driver.delete_all_cookies()
    buka(driver, "/login")
    peran = "pendonor" if role.startswith("pendonor") else role
    klik(driver, By.CSS_SELECTOR, f"button[data-role='{peran}']")
    isi(driver, "email", AKUN[role])
    isi(driver, "password", PASSWORD_BENAR)
    klik(driver, By.CSS_SELECTOR, "form button:not([type='button'])")
    WebDriverWait(driver, TIMEOUT).until(lambda d: path_sekarang(d) != "/login")


def cek_hasil(driver, expected_type, expected_value):
    """Pemeriksa hasil bersama, tiap jenis hasil sama seperti pada test_login."""
    if expected_type == "url":
        WebDriverWait(driver, TIMEOUT).until(EC.url_contains(expected_value))
        assert path_sekarang(driver) == expected_value

    elif expected_type == "keluar_form":
        # Berpindah dari halaman form = server menerima data
        WebDriverWait(driver, TIMEOUT).until(lambda d: path_sekarang(d) != expected_value)

    elif expected_type == "error":
        pesan = WebDriverWait(driver, TIMEOUT).until(
            EC.visibility_of_element_located(KOTAK_ERROR)
        ).text
        assert expected_value in pesan

    elif expected_type == "sukses":
        pesan = WebDriverWait(driver, TIMEOUT).until(
            EC.visibility_of_element_located(KOTAK_SUKSES)
        ).text
        assert expected_value in pesan

    elif expected_type == "peringatan":
        pesan = WebDriverWait(driver, TIMEOUT).until(
            EC.visibility_of_element_located(KOTAK_PERINGATAN)
        ).text
        assert expected_value in pesan

    elif expected_type == "html5_required":
        field = driver.find_element(By.CSS_SELECTOR, f"[name='{expected_value}']")
        assert driver.execute_script("return arguments[0].validity.valueMissing;", field)

    elif expected_type == "html5_invalid":
        # Batas min/max/type ditolak browser sehingga form tidak terkirim
        field = driver.find_element(By.CSS_SELECTOR, f"[name='{expected_value}']")
        assert not driver.execute_script("return arguments[0].validity.valid;", field)

    elif expected_type == "teks":
        tunggu_teks(driver, expected_value)

    elif expected_type == "halaman_memuat":
        WebDriverWait(driver, TIMEOUT).until(lambda d: expected_value in d.page_source)

    elif expected_type == "403":
        WebDriverWait(driver, TIMEOUT).until(lambda d: "403" in d.page_source or "Forbidden" in d.page_source)

    else:
        raise AssertionError(f"expected_type tidak dikenal: {expected_type}")


def kantong_ready(driver, tmp_path, golongan="O", rhesus="pos", komponen="prc", usia_hari=5):
    """Admin PMI mencatat kantong baru lalu meluluskan uji saring (non-reaktif) sehingga berstatus Ready.
    Mengembalikan kode batch. usia_hari = berapa hari lalu darah didonorkan."""
    login(driver, "admin_pmi")
    kode = "UJI-" + uniq().upper()
    buka(driver, "/admin/kantong-darah/create")
    # Halaman mengisi saran kode batch lewat AJAX; tunggu dulu agar tidak menimpa isian tes
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: d.find_element(By.NAME, "kode_batch").get_attribute("value") != "")
    driver.execute_script(
        "window.__p = 0; const f = window.fetch;"
        "window.fetch = (...a) => { window.__p++; return f(...a).finally(() => window.__p--); };")
    isi_js(driver, "kode_batch", kode)
    isi_js(driver, "tanggal_donor", hari(-usia_hari))
    isi(driver, "volume_ml", 350)
    pilih(driver, "komponen", komponen)
    radio(driver, "golongan", golongan)
    radio(driver, "rhesus", rhesus)
    WebDriverWait(driver, TIMEOUT).until(lambda d: d.execute_script("return window.__p === 0"))
    klik(driver, By.XPATH, "//button[contains(normalize-space(),'Simpan Kantong')]")
    cek_hasil(driver, "sukses", kode)

    buka(driver, f"/admin/stok-darah?q={kode}")
    tautan = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, f"//tr[contains(normalize-space(.),'{kode}')]//a[normalize-space()='Ubah']")))
    id_kantong = tautan.get_attribute("href").rstrip("/").split("/")[-2]

    berkas = tmp_path / "berita-acara.pdf"
    berkas.write_bytes(b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")
    buka(driver, f"/admin/uji-saring?batch={id_kantong}")
    radio(driver, "hasil_uji", "non_reaktif")
    isi(driver, "nomor_berita_acara", "BA-" + uniq())
    driver.find_element(By.NAME, "berkas").send_keys(str(berkas))
    klik(driver, By.XPATH, "//button[contains(normalize-space(),'Simpan Hasil')]")
    cek_hasil(driver, "sukses", "Ready")
    return kode

# Folder proyek Laravel (berisi file artisan): induk dari folder tes ini, atau atur lewat BLOODCONNECT_DIR
PROYEK = pathlib.Path(os.getenv("BLOODCONNECT_DIR", pathlib.Path(__file__).resolve().parent.parent))


def jalankan_cek_peringatan():
    """Menjalankan perintah terjadwal yang sama dengan yang dijalankan scheduler tiap jam."""
    hasil = subprocess.run(["php", "artisan", "bloodconnect:cek-peringatan"], cwd=PROYEK,
                           capture_output=True, text=True, timeout=120)
    assert hasil.returncode == 0, f"artisan gagal di {PROYEK}: {hasil.stderr or hasil.stdout}"
    return hasil.stdout


def test_perintah_cek_peringatan_berhasil_dijalankan():
    assert "Selesai:" in jalankan_cek_peringatan()


def test_stok_kritis_dikirim_ke_petugas_bank_darah(driver):
    jalankan_cek_peringatan()
    login(driver, "admin_pmi")
    buka(driver, "/notifikasi?jenis=stok_kritis")
    pesan = tunggu_teks(driver, "Stok kritis: golongan")
    assert "batas minimum" in pesan


def test_peringatan_tidak_dikirim_ganda_pada_hari_yang_sama():
    jalankan_cek_peringatan()                     # pastikan semua peringatan hari ini sudah terkirim
    assert "Selesai: 0 notifikasi baru" in jalankan_cek_peringatan()


def test_fefo_alert_untuk_kantong_segera_kedaluwarsa(driver, tmp_path):
    # PRC (masa simpan 35 hari) berumur 31 hari tersisa 4 hari, kurang dari ambang 7 hari
    kode = kantong_ready(driver, tmp_path, komponen="prc", usia_hari=31)
    jalankan_cek_peringatan()
    login(driver, "admin_pmi")
    buka(driver, "/notifikasi?jenis=kedaluwarsa")
    tunggu_teks(driver, f"Segera kedaluwarsa: {kode}")
