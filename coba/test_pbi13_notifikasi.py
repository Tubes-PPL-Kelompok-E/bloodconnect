"""PBI-13 Notifikasi dalam aplikasi."""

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


def kartu_notif(driver, judul):
    """Kotak notifikasi dengan judul tertentu pada halaman /notifikasi."""
    return WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, f"//div[contains(@class,'rounded-xl')][.//p[contains(normalize-space(),'{judul}')]]")))


def belum_dibaca(driver):
    return driver.find_elements(By.XPATH, "//p[starts-with(normalize-space(),'●')]")


def buat_notifikasi(driver):
    """RS mengajukan permintaan sehingga Petugas Bank Darah (Admin PMI) menerima notifikasi."""
    kode = ajukan(driver)
    login(driver, "admin_pmi")
    buka(driver, "/notifikasi")
    judul = f"Permintaan darah baru {kode}"
    kartu_notif(driver, judul)
    return kode, judul


def test_notifikasi_masuk_ke_petugas_bank_darah(driver):
    kode, judul = buat_notifikasi(driver)
    assert driver.find_element(By.XPATH, f"//p[contains(normalize-space(),'{judul}')]").text.startswith("●")


def test_buka_notifikasi_menandainya_dibaca(driver):
    kode, judul = buat_notifikasi(driver)
    klik(driver, By.XPATH, f"//a[.//p[contains(normalize-space(),'{judul}')]]")
    cek_hasil(driver, "url", "/admin/permintaan-rs")
    buka(driver, "/notifikasi")
    p = WebDriverWait(driver, TIMEOUT).until(EC.presence_of_element_located(
        (By.XPATH, f"//p[contains(normalize-space(),'{judul}')]")))
    assert not p.text.startswith("●")


def test_tandai_semua_dibaca(driver):
    buat_notifikasi(driver)
    assert belum_dibaca(driver)
    klik(driver, By.XPATH, "//button[normalize-space()='Tandai semua dibaca']")
    WebDriverWait(driver, TIMEOUT).until(lambda d: not belum_dibaca(d))


def test_hapus_satu_notifikasi(driver):
    kode, judul = buat_notifikasi(driver)
    klik_el(driver, kartu_notif(driver, judul).find_element(By.XPATH, ".//button[normalize-space()='Hapus']"))
    WebDriverWait(driver, TIMEOUT).until(
        lambda d: not d.find_elements(By.XPATH, f"//p[contains(normalize-space(),'{judul}')]"))


@pytest.mark.parametrize(
    "jenis,tampil",
    [
        # TC-01  Saringan jenis Permintaan menampilkan notifikasi permintaan baru
        ("permintaan", True),
        # TC-02  Saringan jenis Kedaluwarsa tidak menampilkan notifikasi permintaan
        ("kedaluwarsa", False),
    ],
    ids=["TC-01", "TC-02"],
)
def test_saring_jenis(driver, jenis, tampil):
    kode, judul = buat_notifikasi(driver)
    klik(driver, By.CSS_SELECTOR, f"nav a[href*='jenis={jenis}']")
    WebDriverWait(driver, TIMEOUT).until(EC.url_contains(f"jenis={jenis}"))
    if tampil:
        kartu_notif(driver, judul)
    else:
        assert judul not in teks(driver)


@pytest.mark.parametrize(
    "role",
    ["admin_pmi", "petugas_rs", "pendonor"],
    ids=["TC-01", "TC-02", "TC-03"],
)
def test_semua_peran_dapat_membuka_notifikasi(driver, role):
    login(driver, role)
    buka(driver, "/notifikasi")
    cek_hasil(driver, "halaman_memuat", "Pemberitahuan dalam aplikasi untuk akun Anda")


def test_tamu_diarahkan_ke_login(driver):
    buka(driver, "/notifikasi")
    cek_hasil(driver, "url", "/login")
