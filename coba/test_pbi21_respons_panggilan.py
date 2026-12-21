"""PBI-21 Respons pendonor terhadap panggilan donor."""

import os
import re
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


def siapkan_panggilan(driver):
    """Pastikan 'Pendonor Contoh' (akun pendonor uji) punya panggilan yang belum dijawab.
    Bila belum ada, Admin PMI mengirimkannya dengan hanya mencentang pendonor itu."""
    login(driver, "admin_pmi")
    buka(driver, "/admin/panggilan?golongan=O&rhesus=pos&kota=Jakarta+Pusat")
    tunggu_teks(driver, "pendonor sesuai untuk golongan O (+)")
    kotak = driver.find_elements(
        By.XPATH, "//label[.//span[normalize-space()='Pendonor Contoh']]//input[@type='checkbox']")
    if not kotak:
        return          # sudah ada panggilan Terkirim untuk pendonor ini
    driver.execute_script(
        "document.querySelectorAll(\"input[name='pendonor_ids[]']\").forEach(c => c.checked = false);"
        "arguments[0].checked = true;", kotak[0])
    klik(driver, By.XPATH, "//button[normalize-space()='Kirim Panggilan']")
    cek_hasil(driver, "sukses", "1 panggilan terkirim")


def buka_panggilan_terkirim(driver):
    login(driver, "pendonor")
    buka(driver, "/pendonor/panggilan")
    kartu = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[contains(@href,'/pendonor/panggilan/')][.//span[normalize-space()='Menunggu Respons']]")))
    alamat = kartu.get_attribute("href")
    klik_el(driver, kartu)
    WebDriverWait(driver, TIMEOUT).until(EC.url_to_be(alamat))
    return alamat


def test_pendonor_melihat_daftar_panggilan(driver):
    siapkan_panggilan(driver)
    login(driver, "pendonor")
    buka(driver, "/pendonor/panggilan")
    halaman = tunggu_teks(driver, "Panggilan Donor")
    assert "Golongan O (+)" in halaman and "Menunggu Respons" in halaman


@pytest.mark.parametrize(
    "jawaban,tombol,expected_value,label_notifikasi",
    [
        # TC-01  EP kelas valid: pendonor menjawab bersedia
        ("bersedia", "Bersedia Mendonor", "Jawaban Anda: Bersedia", "BERSEDIA"),
        # TC-02  EP kelas valid: pendonor menjawab tidak bersedia
        ("tidak_bersedia", "Tidak Bersedia", "Jawaban Anda: Tidak Bersedia", "TIDAK BERSEDIA"),
    ],
    ids=["TC-01", "TC-02"],
)
def test_pendonor_menjawab_panggilan(driver, jawaban, tombol, expected_value, label_notifikasi):
    siapkan_panggilan(driver)
    buka_panggilan_terkirim(driver)
    klik(driver, By.XPATH, f"//button[@name='jawaban'][contains(normalize-space(),'{tombol}')]")
    cek_hasil(driver, "teks", expected_value)
    # Jawaban tidak dapat diubah: tombol hilang
    assert not driver.find_elements(By.CSS_SELECTOR, "button[name='jawaban']")
    # Petugas yang mengirim panggilan menerima notifikasi respons
    login(driver, "admin_pmi")
    buka(driver, "/notifikasi?jenis=respons")
    tunggu_teks(driver, f"Respons panggilan: Pendonor Contoh {label_notifikasi}")


def test_panggilan_yang_ditarik_tidak_dapat_dijawab(driver):
    siapkan_panggilan(driver)
    login(driver, "admin_pmi")
    buka(driver, "/admin/panggilan")
    baris = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//tbody/tr[contains(normalize-space(.),'Pendonor Contoh')][.//button[normalize-space()='Tarik']]")))
    klik_el(driver, baris.find_element(By.XPATH, ".//button[normalize-space()='Tarik']"))
    setuju_dialog(driver)
    cek_hasil(driver, "sukses", "Panggilan ditarik")

    login(driver, "pendonor")
    buka(driver, "/pendonor/panggilan")
    kartu = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[contains(@href,'/pendonor/panggilan/')][.//span[normalize-space()='Ditarik']]")))
    klik_el(driver, kartu)
    cek_hasil(driver, "teks", "Panggilan ini sudah ditarik oleh UTD PMI. Anda tidak perlu menjawabnya.")
    assert not driver.find_elements(By.CSS_SELECTOR, "button[name='jawaban']")


def test_panggilan_milik_pendonor_lain_ditolak(driver):
    siapkan_panggilan(driver)
    alamat = buka_panggilan_terkirim(driver)
    login(driver, "pendonor2")        # Siti Rahmawati, bukan pemilik panggilan
    driver.get(alamat)
    cek_hasil(driver, "403", "")


@pytest.mark.parametrize(
    "role",
    ["admin_pmi", "petugas_rs"],
    ids=["TC-01", "TC-02"],
)
def test_hak_akses(driver, role):
    login(driver, role)
    buka(driver, "/pendonor/panggilan")
    cek_hasil(driver, "403", "")
