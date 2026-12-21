<?php

use App\Http\Controllers\Admin\AturanPeringatanController;
use App\Http\Controllers\Admin\BatasMinimumController;
use App\Http\Controllers\Admin\KegiatanDonorController;
use App\Http\Controllers\Admin\LokasiPenyimpananController;
use App\Http\Controllers\Pendonor\ProfilController as PendonorProfilController;
use App\Http\Controllers\Admin\PendonorController;
use App\Http\Controllers\Admin\InstansiController;
use App\Http\Controllers\Admin\KantongDarahController;
use App\Http\Controllers\Admin\UjiSaringController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Pendonor\DashboardController as PendonorDashboardController;
use App\Http\Controllers\Pendonor\KegiatanController as PendonorKegiatanController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\PemusnahanController;
use App\Http\Controllers\Admin\PanggilanController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\Rs\PermintaanController as RsPermintaanController;
use App\Http\Controllers\Admin\PermintaanController;

Route::get('/', fn () => Auth::check()
    ? redirect()->route(Auth::user()->homeRoute())
    : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

    // Registrasi pendonor (dibatasi 5 percobaan per menit per IP)
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1')->name('register.store');

    // Lupa kata sandi 
    Route::get('/forgot-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'send'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    // Data dashboard 
    Route::get('/dashboard/data', [DashboardController::class, 'data'])
        ->middleware('role:admin_pmi|petugas_rs')->name('dashboard.data');
    // Notifikasi dalam aplikasi (semua pengguna yang login)
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::delete('/notifikasi/dibaca', [NotifikasiController::class, 'hapusDibaca'])->name('notifikasi.hapus-dibaca');
    Route::delete('/notifikasi/{notifikasi}', [NotifikasiController::class, 'hapus'])->name('notifikasi.hapus');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::get('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');
});

// Admin RS
Route::get('/petugas/dashboard', [DashboardController::class, 'rs'])
    ->middleware(['auth', 'role:petugas_rs'])->name('petugas.dashboard');

    // Permintaan darah dari sisi Admin RS
Route::middleware(['auth', 'role:petugas_rs'])->prefix('rs')->group(function () {
    Route::get('permintaan', [RsPermintaanController::class, 'index'])->name('rs.permintaan');
    Route::get('permintaan/buat', [RsPermintaanController::class, 'create'])->name('rs.permintaan.create');
    Route::post('permintaan', [RsPermintaanController::class, 'store'])->name('rs.permintaan.store');
    Route::get('permintaan/{permintaan}', [RsPermintaanController::class, 'show'])->name('rs.permintaan.show');
    Route::get('permintaan/{permintaan}/ubah', [RsPermintaanController::class, 'edit'])->name('rs.permintaan.edit');
    Route::put('permintaan/{permintaan}', [RsPermintaanController::class, 'update'])->name('rs.permintaan.update');
    Route::post('permintaan/{permintaan}/konfirmasi', [RsPermintaanController::class, 'konfirmasi'])->name('rs.permintaan.konfirmasi');
    Route::patch('permintaan/{permintaan}/catatan', [RsPermintaanController::class, 'ubahCatatan'])->name('rs.permintaan.catatan');
    Route::patch('permintaan/{permintaan}/batalkan', [RsPermintaanController::class, 'batalkan'])->name('rs.permintaan.batalkan');
    Route::get('penerimaan', [RsPermintaanController::class, 'riwayatPenerimaan'])->name('rs.penerimaan');
    Route::post('permintaan/{permintaan}/batalkan-konfirmasi', [RsPermintaanController::class, 'batalkanKonfirmasi'])->name('rs.permintaan.batalkan-konfirmasi');
});

// Pendonor
Route::middleware(['auth', 'role:pendonor'])->prefix('pendonor')->group(function () {
    Route::get('dashboard', [PendonorDashboardController::class, 'index'])->name('pendonor.dashboard');
    Route::get('riwayat', [PendonorDashboardController::class, 'riwayat'])->name('pendonor.riwayat');
    Route::get('kegiatan', [PendonorKegiatanController::class, 'index'])->name('pendonor.kegiatan');
    Route::post('kegiatan/{kegiatan}/daftar', [PendonorKegiatanController::class, 'daftar'])->name('pendonor.kegiatan.daftar');
    Route::delete('kegiatan/{kegiatan}/daftar', [PendonorKegiatanController::class, 'batal'])->name('pendonor.kegiatan.batal');
    Route::get('panggilan', [PendonorPanggilanController::class, 'index'])->name('pendonor.panggilan');
    Route::get('panggilan/{panggilan}', [PendonorPanggilanController::class, 'show'])->name('pendonor.panggilan.show');
    Route::post('panggilan/{panggilan}/respons', [PendonorPanggilanController::class, 'respons'])->name('pendonor.panggilan.respons');
    Route::get('profil', [PendonorProfilController::class, 'show'])->name('pendonor.profil');
    Route::put('profil', [PendonorProfilController::class, 'update'])->name('pendonor.profil.update');
});

// Admin PMI (Petugas Bank Darah)
Route::middleware(['auth', 'role:admin_pmi'])->prefix('admin')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'admin'])->name('admin.dashboard');
    Route::get('batas-minimum', [BatasMinimumController::class, 'index'])->name('admin.batas-minimum');
    Route::put('batas-minimum', [BatasMinimumController::class, 'update'])->name('admin.batas-minimum.update');
    Route::delete('batas-minimum', [BatasMinimumController::class, 'reset'])->name('admin.batas-minimum.reset');

    // Aturan peringatan otomatis (stok kritis dan kantong hampir kedaluwarsa) + riwayat peringatan
    Route::get('aturan-peringatan', [AturanPeringatanController::class, 'index'])->name('admin.aturan-peringatan');
    Route::post('aturan-peringatan', [AturanPeringatanController::class, 'store'])->name('admin.aturan-peringatan.store');
    Route::put('aturan-peringatan/{aturan}', [AturanPeringatanController::class, 'update'])->name('admin.aturan-peringatan.update');
    Route::delete('aturan-peringatan/{aturan}', [AturanPeringatanController::class, 'destroy'])->name('admin.aturan-peringatan.destroy');
    Route::get('stok-darah', [KantongDarahController::class, 'index'])->name('admin.stok');
    // Permintaan darah rumah sakit (PBI-14)
    Route::get('permintaan-rs', [PermintaanController::class, 'index'])->name('admin.permintaan');
    Route::get('permintaan-rs/create', [PermintaanController::class, 'create'])->name('admin.permintaan.create');
    Route::post('permintaan-rs', [PermintaanController::class, 'store'])->name('admin.permintaan.store');

   
    Route::get('kantong-darah/create', [KantongDarahController::class, 'create'])->name('admin.kantong.create');
    Route::get('kantong-darah/cek-batch', [KantongDarahController::class, 'cekBatch'])->name('admin.kantong.cek');
    Route::post('kantong-darah', [KantongDarahController::class, 'store'])->name('admin.kantong.store');
    Route::get('kantong-darah/{kantong}/ubah', [KantongDarahController::class, 'edit'])->name('admin.kantong.edit');
    Route::put('kantong-darah/{kantong}', [KantongDarahController::class, 'update'])->name('admin.kantong.update');
    Route::delete('kantong-darah/{kantong}', [KantongDarahController::class, 'destroy'])->name('admin.kantong.destroy');
    Route::patch('kantong-darah/{kantong}/musnahkan', [KantongDarahController::class, 'musnahkan'])->name('admin.kantong.musnahkan');

    Route::get('uji-saring', [UjiSaringController::class, 'index'])->name('admin.uji-saring');
    Route::post('uji-saring/{kantong}', [UjiSaringController::class, 'store'])->name('admin.uji-saring.store');
    Route::get('uji-saring/{kantong}/berkas', [UjiSaringController::class, 'berkas'])->name('admin.uji-saring.berkas');
    
 // Laporan bulanan pasokan + ekspor
    Route::get('laporan', [LaporanController::class, 'index'])->name('admin.laporan');
    Route::get('laporan/ekspor/{format}', [LaporanController::class, 'export'])->name('admin.laporan.ekspor');


    // Kantong kedaluwarsa dan pemusnahan
    Route::get('kedaluwarsa', [PemusnahanController::class, 'kedaluwarsa'])->name('admin.kedaluwarsa');
    Route::post('kedaluwarsa/periksa', [PemusnahanController::class, 'periksa'])->name('admin.kedaluwarsa.periksa');

    Route::get('pemusnahan', [PemusnahanController::class, 'index'])->name('admin.pemusnahan');
    Route::get('pemusnahan/buat', [PemusnahanController::class, 'create'])->name('admin.pemusnahan.create');
    Route::post('pemusnahan', [PemusnahanController::class, 'store'])->name('admin.pemusnahan.store');
    Route::get('pemusnahan/{pemusnahan}', [PemusnahanController::class, 'show'])->name('admin.pemusnahan.show');
    Route::get('pemusnahan/{pemusnahan}/ubah', [PemusnahanController::class, 'edit'])->name('admin.pemusnahan.edit');
    Route::put('pemusnahan/{pemusnahan}', [PemusnahanController::class, 'update'])->name('admin.pemusnahan.update');
    Route::delete('pemusnahan/{pemusnahan}', [PemusnahanController::class, 'destroy'])->name('admin.pemusnahan.destroy');

    
    // Panggil pendonor (pencocokan golongan darah)
    Route::get('panggilan', [PanggilanController::class, 'index'])->name('admin.panggilan');
    Route::post('panggilan', [PanggilanController::class, 'store'])->name('admin.panggilan.store');
    Route::delete('panggilan/{panggilan}', [PanggilanController::class, 'tarik'])->name('admin.panggilan.tarik');
    
    // Lokasi penyimpanan kantong
    Route::get('lokasi-penyimpanan', [LokasiPenyimpananController::class, 'index'])->name('admin.lokasi');
    Route::post('lokasi-penyimpanan', [LokasiPenyimpananController::class, 'store'])->name('admin.lokasi.store');
    Route::put('lokasi-penyimpanan/{lokasi}', [LokasiPenyimpananController::class, 'update'])->name('admin.lokasi.update');
    Route::delete('lokasi-penyimpanan/{lokasi}', [LokasiPenyimpananController::class, 'destroy'])->name('admin.lokasi.destroy');

    // Kegiatan donor dan data pendonor
    Route::get('kegiatan-donor', [KegiatanDonorController::class, 'index'])->name('admin.kegiatan');
    Route::get('kegiatan-donor/buat', [KegiatanDonorController::class, 'create'])->name('admin.kegiatan.create');
    Route::post('kegiatan-donor', [KegiatanDonorController::class, 'store'])->name('admin.kegiatan.store');
    Route::get('kegiatan-donor/{kegiatan}', [KegiatanDonorController::class, 'show'])->name('admin.kegiatan.show');
    Route::get('kegiatan-donor/{kegiatan}/ubah', [KegiatanDonorController::class, 'edit'])->name('admin.kegiatan.edit');
    Route::put('kegiatan-donor/{kegiatan}', [KegiatanDonorController::class, 'update'])->name('admin.kegiatan.update');
    Route::patch('kegiatan-donor/{kegiatan}/tutup', [KegiatanDonorController::class, 'tutup'])->name('admin.kegiatan.tutup');
    Route::patch('kegiatan-donor/{kegiatan}/batalkan', [KegiatanDonorController::class, 'batalkan'])->name('admin.kegiatan.batalkan');
    Route::patch('kegiatan-donor/{kegiatan}/kehadiran/{pendaftaran}', [KegiatanDonorController::class, 'kehadiran'])->name('admin.kegiatan.kehadiran');
    Route::delete('kegiatan-donor/{kegiatan}', [KegiatanDonorController::class, 'destroy'])->name('admin.kegiatan.destroy');

    Route::get('pendonor', [PendonorController::class, 'index'])->name('admin.pendonor');
    Route::get('pendonor/buat', [PendonorController::class, 'create'])->name('admin.pendonor.create');
    Route::post('pendonor', [PendonorController::class, 'store'])->name('admin.pendonor.store');
    Route::get('pendonor/{pendonor}', [PendonorController::class, 'show'])->name('admin.pendonor.show');
    Route::get('pendonor/{pendonor}/ubah', [PendonorController::class, 'edit'])->name('admin.pendonor.edit');
    Route::put('pendonor/{pendonor}', [PendonorController::class, 'update'])->name('admin.pendonor.update');
    Route::delete('pendonor/{pendonor}', [PendonorController::class, 'destroy'])->name('admin.pendonor.destroy');
    Route::post('pendonor/{pendonor}/donasi', [PendonorController::class, 'catatDonasi'])->name('admin.pendonor.donasi');
    Route::put('pendonor/{pendonor}/donasi/{donasi}', [PendonorController::class, 'ubahDonasi'])->name('admin.pendonor.donasi.update');
    Route::delete('pendonor/{pendonor}/donasi/{donasi}', [PendonorController::class, 'hapusDonasi'])->name('admin.pendonor.donasi.destroy');
    Route::post('pendonor/{pendonor}/pemeriksaan', [PendonorController::class, 'periksa'])->name('admin.pendonor.pemeriksaan');

    // Panggil pendonor (pencocokan golongan darah)
    Route::get('panggilan', [PanggilanController::class, 'index'])->name('admin.panggilan');
    Route::post('panggilan', [PanggilanController::class, 'store'])->name('admin.panggilan.store');
    Route::delete('panggilan/{panggilan}', [PanggilanController::class, 'tarik'])->name('admin.panggilan.tarik');
    Route::put('panggilan/{panggilan}', [PanggilanController::class, 'update'])->name('admin.panggilan.update');

    // Instansi (PMI dan rumah sakit), akun pengguna
    Route::resource('instansi', InstansiController::class)->except(['show']);

    Route::resource('users', UserController::class)->except(['show']);
    Route::put('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::patch('users/{id}/restore', [UserController::class, 'restore'])->name('users.restore');
});
