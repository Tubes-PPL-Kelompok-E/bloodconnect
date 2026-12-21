"""PBI-24 Log audit transaksi dan catatan tinjauan."""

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


# ---------- alur permintaan darah (dipakai PBI-14 sampai PBI-19)

LACAK = {}   # kode permintaan -> alamat halaman detailnya di sisi rumah sakit


@pytest.fixture(scope="module", autouse=True)
def stok_cukup():
    """Tiap pengiriman memakai kantong, jadi stok O+ PRC diisi ulang langsung ke basis data bila kurang dari 30.
    Bersifat bantuan: bila psycopg2 atau koneksi basis data tidak tersedia, langkah ini dilewati."""
    try:
        import psycopg2
        sambungan = psycopg2.connect(
            host=os.getenv("DB_HOST", "127.0.0.1"), port=os.getenv("DB_PORT", "5432"),
            dbname=os.getenv("DB_DATABASE", "bloodconnect"), user=os.getenv("DB_USERNAME", "postgres"),
            password=os.getenv("DB_PASSWORD", "root"))
    except Exception:
        return
    with sambungan, sambungan.cursor() as c:
        c.execute("SELECT count(*) FROM kantong_darah WHERE status='ready' AND golongan='O' AND rhesus='pos'"
                  " AND komponen='prc' AND tanggal_kedaluwarsa >= current_date + 10")
        kurang = 30 - c.fetchone()[0]
        for _ in range(max(0, kurang)):
            c.execute(
                "INSERT INTO kantong_darah (kode_batch, tanggal_donor, volume_ml, komponen, golongan, rhesus,"
                " tanggal_kedaluwarsa, status, lokasi_simpan, hasil_uji, created_at, updated_at)"
                " VALUES (%s, current_date - 3, 350, 'prc', 'O', 'pos', current_date + 39, 'ready', 'Cold Room 1',"
                " 'non_reaktif', now(), now())", ("ISI-" + uniq().upper(),))
    sambungan.close()

def ajukan(driver, jumlah=1, prioritas="rutin", golongan="O", rhesus="pos", komponen="prc"):
    """Petugas RS mengajukan permintaan darah lewat form; mengembalikan kode REQ-..."""
    login(driver, "petugas_rs")
    buka(driver, "/rs/permintaan/buat")
    isi(driver, "nama_pasien", "Pasien " + uniq())
    isi(driver, "no_rm", "RM-" + uniq())
    radio(driver, "prioritas", prioritas)
    pilih(driver, "golongan", golongan)
    pilih(driver, "rhesus", rhesus)
    pilih(driver, "komponen", komponen)
    isi(driver, "jumlah", jumlah)
    klik(driver, By.XPATH, "//button[normalize-space()='Kirim Permintaan']")
    WebDriverWait(driver, TIMEOUT).until(EC.url_matches(r"/rs/permintaan/\d+$"))
    judul = WebDriverWait(driver, TIMEOUT).until(
        EC.visibility_of_element_located((By.CSS_SELECTOR, "h1"))).text
    kode = re.search(r"REQ-\d{4}-\d+", judul).group(0)
    LACAK[kode] = path_sekarang(driver)
    return kode


def buka_rs(driver, kode):
    """Admin RS membuka halaman detail permintaannya."""
    login(driver, "petugas_rs")
    buka(driver, LACAK[kode])


def kartu_admin(driver, kode, status):
    """Kartu permintaan `kode` pada daftar Admin PMI (disaring menurut status)."""
    buka(driver, f"/admin/permintaan-rs?status={status}")
    return WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, f"//article[.//span[normalize-space()='Req #{kode}']]")))


def buka_panel(driver, kartu, awalan_id):
    """Buka panel aksi (validasi-, tolak-, lacak-) pada kartu."""
    klik_el(driver, kartu.find_element(By.XPATH, f".//button[starts-with(@data-panel,'{awalan_id}')]"))


def isi_di(kartu, name, nilai):
    el = kartu.find_element(By.CSS_SELECTOR, f"[name='{name}']")
    el.clear()
    if str(nilai) != "":
        el.send_keys(str(nilai))


def kirim_panel(driver, kartu, awalan_id):
    klik_el(driver, kartu.find_element(By.XPATH, f".//form[starts-with(@id,'{awalan_id}')]//button[not(@type='button')]"))


def validasi(driver, kode, kurir="Kurir Uji", kendaraan="B 1234 PMI", menit="", sebagian=False):
    """Admin PMI memvalidasi permintaan dan menugaskan kurir (belum membaca hasilnya)."""
    login(driver, "admin_pmi")
    kartu = kartu_admin(driver, kode, "menunggu")
    buka_panel(driver, kartu, "validasi-")
    isi_di(kartu, "kurir_nama", kurir)
    isi_di(kartu, "kurir_kendaraan", kendaraan)
    isi_di(kartu, "estimasi_menit", menit)
    if sebagian:
        klik_el(driver, kartu.find_element(By.CSS_SELECTOR, "input[name='sebagian']"))
    kirim_panel(driver, kartu, "validasi-")


def kirim_dalam_perjalanan(driver, jumlah=1):
    """Ajukan lalu validasi satu permintaan sampai berstatus Dalam Perjalanan; kembalikan kodenya."""
    kode = ajukan(driver, jumlah=jumlah)
    validasi(driver, kode)
    cek_hasil(driver, "sukses", "divalidasi")
    return kode


def baris_log(driver):
    return driver.find_elements(By.CSS_SELECTOR, "section a[href*='/admin/log-audit/']:not([href*='ekspor'])")


def buka_log(driver, query=""):
    login(driver, "admin_pmi")
    buka(driver, "/admin/log-audit" + query)
    tunggu_teks(driver, "Log Audit")


def terapkan(driver):
    klik(driver, By.XPATH, "//button[normalize-space()='Terapkan']")


def test_log_audit_menampilkan_entri_terbaru_dulu(driver):
    buka_log(driver)
    nomor = [int(re.search(r"#(\d+)", b.text).group(1)) for b in baris_log(driver)]
    assert len(nomor) > 1
    assert nomor == sorted(nomor, reverse=True)


@pytest.mark.parametrize(
    "aksi,label",
    [
        # TC-01  Saringan aksi "Kantong masuk"
        ("kantong_masuk", "Kantong masuk"),
        # TC-02  Saringan aksi "Kantong dimusnahkan"
        ("kantong_dimusnahkan", "Kantong dimusnahkan"),
    ],
    ids=["TC-01", "TC-02"],
)
def test_saring_berdasarkan_aksi(driver, aksi, label):
    buka_log(driver)
    Select(driver.find_element(By.CSS_SELECTOR, "select[name='aksi']")).select_by_value(aksi)
    terapkan(driver)
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(f"aksi={aksi}"))
    entri = baris_log(driver)
    assert entri
    assert all(label in e.text for e in entri)


def test_saring_pengguna_tanpa_hasil(driver):
    buka_log(driver)
    isi(driver, "pengguna", "tidak-ada-" + uniq())
    terapkan(driver)
    cek_hasil(driver, "teks", "Data log tidak ditemukan untuk filter ini.")


@pytest.mark.parametrize(
    "dari,sampai,expected_type,expected_value",
    [
        # TC-01  EP kelas valid: rentang tanggal wajar
        (-30, 0, "teks", "Log Audit"),
        # TC-02  BVA sampai = dari: batas rentang yang masih sah
        (-5, -5, "teks", "Log Audit"),
        # TC-03  BVA sampai sehari sebelum dari: ditolak
        (-5, -6, "error", "Tanggal akhir tidak boleh sebelum tanggal awal."),
    ],
    ids=["TC-01", "TC-02", "TC-03"],
)
def test_saring_rentang_tanggal(driver, dari, sampai, expected_type, expected_value):
    buka_log(driver)
    isi_js(driver, "dari", hari(dari))
    isi_js(driver, "sampai", hari(sampai))
    terapkan(driver)
    cek_hasil(driver, expected_type, expected_value)


def test_aksi_pengguna_tercatat_otomatis_di_log(driver):
    kode = ajukan(driver)
    buka_log(driver, "?entitas=permintaan")
    tunggu_teks(driver, f"Permintaan {kode} diajukan oleh")


def buka_detail_pertama(driver):
    buka_log(driver)
    klik_el(driver, baris_log(driver)[0])
    WebDriverWait(driver, TIMEOUT).until(EC.url_matches(r"/admin/log-audit/\d+$"))
    tunggu_teks(driver, "Catatan tinjauan")


def test_detail_log_menampilkan_nilai_sebelum_dan_sesudah(driver):
    buka_detail_pertama(driver)
    halaman = teks(driver)
    for kata in ["Waktu", "Pengguna", "Entitas", "Nilai sebelum", "Nilai sesudah"]:
        assert kata in halaman


@pytest.mark.parametrize(
    "catatan,expected_type,expected_value",
    [
        # TC-01  EP kelas valid: catatan singkat
        ("Sudah ditinjau Selenium", "sukses", "Catatan tinjauan disimpan. Catatan tidak dapat diubah atau dihapus."),
        # TC-02  BVA 1000 karakter: batas atas panjang catatan
        ("a" * 1000, "sukses", "Catatan tinjauan disimpan."),
        # TC-03  EP kelas invalid: catatan kosong
        ("", "html5_required", "catatan"),
    ],
    ids=["TC-01", "TC-02", "TC-03"],
)
def test_catatan_tinjauan(driver, catatan, expected_type, expected_value):
    buka_detail_pertama(driver)
    isi(driver, "catatan", catatan)
    klik(driver, By.XPATH, "//button[normalize-space()='Simpan Catatan']")
    cek_hasil(driver, expected_type, expected_value)
    if expected_type == "sukses":
        assert catatan[:20] in teks(driver)


def test_batas_1001_karakter_dipotong_browser(driver):
    buka_detail_pertama(driver)
    isi(driver, "catatan", "b" * 1001)
    nilai = driver.find_element(By.CSS_SELECTOR, "[name='catatan']").get_attribute("value")
    assert len(nilai) == 1000                               # maxlength=1000 menahan karakter ke-1001


def test_log_tidak_dapat_diubah_atau_dihapus(driver):
    buka_detail_pertama(driver)
    assert not driver.find_elements(By.XPATH, "//button[normalize-space()='Hapus' or normalize-space()='Ubah']")
    assert not driver.find_elements(By.XPATH, "//a[normalize-space()='Ubah' or normalize-space()='Hapus']")


def test_ekspor_csv_sesuai_filter(driver):
    buka_log(driver, "?aksi=kantong_masuk")
    tautan = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, "//a[normalize-space()='CSV']"))).get_attribute("href")
    assert "aksi=kantong_masuk" in tautan
    cookie = "; ".join(f"{c['name']}={c['value']}" for c in driver.get_cookies())
    with urllib.request.urlopen(urllib.request.Request(tautan, headers={"Cookie": cookie}), timeout=30) as r:
        assert r.status == 200 and "csv" in r.headers.get("Content-Type", "")
        baris = list(csv.reader(io.StringIO(r.read().decode("utf-8-sig"))))
    assert len(baris) > 1
    assert all("Kantong masuk" in " ".join(b) or "kantong_masuk" in " ".join(b) for b in baris[1:])


@pytest.mark.parametrize(
    "role",
    ["petugas_rs", "pendonor"],
    ids=["TC-01", "TC-02"],
)
def test_hak_akses(driver, role):
    login(driver, role)
    buka(driver, "/admin/log-audit")
    cek_hasil(driver, "403", "")
