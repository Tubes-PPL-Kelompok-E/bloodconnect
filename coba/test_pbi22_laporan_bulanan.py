"""PBI-22 Laporan bulanan pasokan dan ekspor Excel/CSV."""

import os
import re
import csv
import io
import urllib.request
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


def unduh(driver, url):
    """Unduh berkas dengan sesi login browser; mengembalikan (kode status, jenis isi, isi mentah)."""
    cookie = "; ".join(f"{c['name']}={c['value']}" for c in driver.get_cookies())
    permintaan = urllib.request.Request(BASE_URL + url, headers={"Cookie": cookie})
    with urllib.request.urlopen(permintaan, timeout=30) as r:
        return r.status, r.headers.get("Content-Type", ""), r.read()


def angka(sel):
    return int(sel.text.replace("+", "").replace("-", "") or 0)


def tabel_rekap(driver):
    WebDriverWait(driver, TIMEOUT).until(EC.visibility_of_element_located((By.ID, "tblRekap")))
    return driver.find_elements(By.CSS_SELECTOR, "#tblRekap tbody tr")


def test_rekap_menampilkan_delapan_golongan_dan_total(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan")
    baris = tabel_rekap(driver)
    assert len(baris) == 9                                  # 4 golongan x 2 rhesus + baris total
    assert baris[0].text.startswith("Gol. A (+)")
    assert baris[-1].text.upper().startswith("TOTAL KESELURUHAN")   # CSS uppercase memengaruhi teks Selenium


def test_total_sama_dengan_jumlah_baris_golongan(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan")
    baris = tabel_rekap(driver)
    for kolom in range(1, 6):
        jumlah = sum(angka(b.find_elements(By.TAG_NAME, "td")[kolom]) for b in baris[:-1])
        total = angka(baris[-1].find_elements(By.TAG_NAME, "td")[kolom])
        assert jumlah == total, f"kolom {kolom}: jumlah baris {jumlah} != total {total}"


@pytest.mark.parametrize(
    "selisih_tahun,bulan,valid",
    [
        # TC-01  BVA bulan 1 pada tahun lalu: batas bawah bulan
        (-1, 1, True),
        # TC-02  BVA bulan 12 pada tahun lalu: batas atas bulan
        (-1, 12, True),
        # TC-03  BVA bulan 0: di bawah batas bawah
        (-1, 0, False),
        # TC-04  BVA bulan 13: di atas batas atas
        (-1, 13, False),
        # TC-05  EP kelas invalid: periode di masa depan (tahun depan)
        (1, 1, False),
    ],
    ids=["TC-01", "TC-02", "TC-03", "TC-04", "TC-05"],
)
def test_validasi_periode(driver, selisih_tahun, bulan, valid):
    login(driver, "admin_pmi")
    buka(driver, f"/admin/laporan?tahun={date.today().year + selisih_tahun}&bulan={bulan}")
    if valid:
        assert tabel_rekap(driver)
        assert not driver.find_elements(*KOTAK_ERROR)
    else:
        cek_hasil(driver, "error", "Periode tidak valid atau berada di masa depan.")


def test_ekspor_csv_berisi_judul_kolom_dan_semua_golongan(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan")
    tautan = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[normalize-space()='Ekspor CSV']"))).get_attribute("href")
    status, jenis, isi_berkas = unduh(driver, tautan[len(BASE_URL):])
    assert status == 200 and "csv" in jenis
    baris = list(csv.reader(io.StringIO(isi_berkas.decode("utf-8-sig"))))
    assert baris[0] == ["Golongan Darah", "Kantong Masuk", "Keluar (Terkirim RS)", "Kedaluwarsa",
                        "Dimusnahkan", "Stok Siap (Ready)"]
    assert len(baris) == 10                                 # judul + 8 golongan + total


def test_ekspor_excel_menghasilkan_berkas_xlsx(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan")
    tautan = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[contains(normalize-space(),'Ekspor Excel')]"))).get_attribute("href")
    status, jenis, isi_berkas = unduh(driver, tautan[len(BASE_URL):])
    assert status == 200 and "spreadsheetml" in jenis
    assert isi_berkas[:2] == b"PK"                          # xlsx adalah arsip zip


def test_ekspor_tercatat_di_log_audit(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan")
    tautan = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[normalize-space()='Ekspor CSV']"))).get_attribute("href")
    unduh(driver, tautan[len(BASE_URL):])
    buka(driver, "/admin/log-audit?aksi=laporan_diekspor")
    tunggu_teks(driver, "diekspor (CSV)")


def test_format_ekspor_tidak_dikenal_menghasilkan_404(driver):
    login(driver, "admin_pmi")
    buka(driver, "/admin/laporan/ekspor/pdf")
    assert "404" in driver.page_source or "Not Found" in driver.page_source


@pytest.mark.parametrize(
    "role",
    ["petugas_rs", "pendonor"],
    ids=["TC-01", "TC-02"],
)
def test_hak_akses(driver, role):
    login(driver, role)
    buka(driver, "/admin/laporan")
    cek_hasil(driver, "403", "")
