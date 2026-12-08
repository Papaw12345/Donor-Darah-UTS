<?php

use App\Http\Controllers\AdminAmbangPersediaanController;
use App\Http\Controllers\AdminAnalitikController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminJadwalController;
use App\Http\Controllers\AdminPertanyaanKuesionerController;
use App\Http\Controllers\AdminPetugasController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PendonorDashboardController;
use App\Http\Controllers\PendonorDonorBerikutnyaController;
use App\Http\Controllers\PendonorJadwalController;
use App\Http\Controllers\PendonorKodeCheckinController;
use App\Http\Controllers\PendonorKuesionerController;
use App\Http\Controllers\PendonorPemberitahuanController;
use App\Http\Controllers\PendonorPemesananController;
use App\Http\Controllers\PendonorProfileController;
use App\Http\Controllers\PendonorRiwayatController;
use App\Http\Controllers\PetugasCheckinController;
use App\Http\Controllers\PetugasDashboardController;
use App\Http\Controllers\PetugasDistribusiController;
use App\Http\Controllers\PetugasKuesionerController;
use App\Http\Controllers\PetugasPemanggilanController;
use App\Http\Controllers\PetugasPemberitahuanController;
use App\Http\Controllers\PetugasPenyumbanganController;
use App\Http\Controllers\PetugasPelulusanController;
use App\Http\Controllers\PetugasPersediaanController;
use App\Http\Controllers\PetugasPersediaanRendahController;
use App\Http\Controllers\PetugasSeleksiController;
use App\Http\Controllers\PetugasTinjauanKuesionerController;
use App\Http\Controllers\PetugasUnitKomponenController;
use App\Http\Controllers\WilayahController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Master wilayah publik (baca-saja) untuk pilihan bertingkat di form registrasi & profil.
Route::get('/wilayah/anak', [WilayahController::class, 'anak'])
    ->middleware('throttle:60,1')
    ->name('wilayah.anak');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.authenticate');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/pendonor', [PendonorDashboardController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.home');

    Route::get('/pendonor/donor-berikutnya', [PendonorDonorBerikutnyaController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.donor-berikutnya.index');

    Route::get('/pendonor/riwayat', [PendonorRiwayatController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.riwayat.index');

    Route::get('/pendonor/pemberitahuan', [PendonorPemberitahuanController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemberitahuan.index');

    Route::get('/pendonor/pemberitahuan/{pemberitahuan}', [PendonorPemberitahuanController::class, 'show'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemberitahuan.show');

    Route::patch('/pendonor/pemberitahuan/{pemberitahuan}/dibaca', [PendonorPemberitahuanController::class, 'read'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemberitahuan.read');

    Route::get('/pendonor/profil', [PendonorProfileController::class, 'show'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.profil.show');

    Route::put('/pendonor/profil', [PendonorProfileController::class, 'update'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.profil.update');

    Route::get('/pendonor/jadwal', [PendonorJadwalController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.jadwal.index');

    Route::get('/pendonor/pemesanan', [PendonorPemesananController::class, 'index'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemesanan.index');

    Route::post('/pendonor/jadwal/{jadwal}/pemesanan', [PendonorPemesananController::class, 'store'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemesanan.store');

    Route::patch('/pendonor/pemesanan/{pemesanan}/batalkan', [PendonorPemesananController::class, 'cancel'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.pemesanan.cancel');

    Route::get('/pendonor/pemesanan/{pemesanan}/kuesioner', [PendonorKuesionerController::class, 'show'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.kuesioner.show');

    Route::post('/pendonor/pemesanan/{pemesanan}/kuesioner', [PendonorKuesionerController::class, 'store'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.kuesioner.store');

    Route::get('/pendonor/pemesanan/{pemesanan}/kode-checkin', [PendonorKodeCheckinController::class, 'show'])
        ->middleware('role:PENDONOR')
        ->name('pendonor.kode-checkin.show');

    Route::get('/petugas', [PetugasDashboardController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.home');

    Route::get('/petugas/jadwal', [PetugasDashboardController::class, 'jadwal'])
        ->middleware('role:PETUGAS')
        ->name('petugas.jadwal.index');

    Route::get('/petugas/riwayat-pelayanan',
        [PetugasDashboardController::class, 'riwayatPelayanan'])
        ->middleware('role:PETUGAS')
        ->name('petugas.riwayat-pelayanan.index');
    Route::get('/petugas/check-in', [PetugasCheckinController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.check-in.index');

    Route::post('/petugas/check-in', [PetugasCheckinController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.check-in.store');

    Route::patch('/petugas/pemesanan/{pemesanan}/tidak-hadir', [PetugasCheckinController::class, 'markNoShow'])
        ->middleware('role:PETUGAS')
        ->name('petugas.pemesanan.tidak-hadir');

    Route::patch('/petugas/jadwal/{jadwal}/tidak-hadir', [PetugasCheckinController::class, 'markNoShowJadwal'])
        ->middleware('role:PETUGAS')
        ->name('petugas.jadwal.tidak-hadir');

    Route::get('/petugas/pemesanan/{pemesanan}/kuesioner', [PetugasKuesionerController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.kuesioner.show');

    Route::get('/petugas/tinjauan-kuesioner', [PetugasTinjauanKuesionerController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.tinjauan-kuesioner.index');

    Route::get('/petugas/tinjauan-kuesioner/{pemesanan}', [PetugasTinjauanKuesionerController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.tinjauan-kuesioner.show');

    Route::post('/petugas/tinjauan-kuesioner/{pemesanan}', [PetugasTinjauanKuesionerController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.tinjauan-kuesioner.store');

    Route::get('/petugas/seleksi', [PetugasSeleksiController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.seleksi.index');

    Route::get('/petugas/pemesanan/{pemesanan}/seleksi', [PetugasSeleksiController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.seleksi.show');

    Route::post('/petugas/pemesanan/{pemesanan}/seleksi', [PetugasSeleksiController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.seleksi.store');

    Route::get('/petugas/penyumbangan', [PetugasPenyumbanganController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.penyumbangan.index');

    Route::get('/petugas/seleksi/{seleksi}/penyumbangan', [PetugasPenyumbanganController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.penyumbangan.show');

    Route::post('/petugas/seleksi/{seleksi}/penyumbangan', [PetugasPenyumbanganController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.penyumbangan.store');

    Route::get('/petugas/unit-komponen', [PetugasUnitKomponenController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.unit-komponen.index');

    Route::get('/petugas/penyumbangan/{penyumbangan}/unit-komponen', [PetugasUnitKomponenController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.unit-komponen.show');

    Route::post('/petugas/penyumbangan/{penyumbangan}/unit-komponen', [PetugasUnitKomponenController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.unit-komponen.store');
    Route::get('/petugas/pelulusan', [PetugasPelulusanController::class, 'index'])->middleware('role:PETUGAS')->name('petugas.pelulusan.index');
    Route::get('/petugas/pelulusan/{unit}', [PetugasPelulusanController::class, 'show'])->middleware('role:PETUGAS')->name('petugas.pelulusan.show');
    Route::post('/petugas/pelulusan/{unit}', [PetugasPelulusanController::class, 'store'])->middleware('role:PETUGAS')->name('petugas.pelulusan.store');

    Route::get('/petugas/distribusi', [PetugasDistribusiController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.distribusi.index');

    Route::get('/petugas/distribusi/{unit}', [PetugasDistribusiController::class, 'show'])
        ->middleware('role:PETUGAS')
        ->name('petugas.distribusi.show');

    Route::post('/petugas/distribusi/{unit}', [PetugasDistribusiController::class, 'store'])
        ->middleware('role:PETUGAS')
        ->name('petugas.distribusi.store');

    Route::get('/petugas/persediaan', [PetugasPersediaanController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.persediaan.index');

    Route::get('/petugas/persediaan-rendah', [PetugasPersediaanRendahController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.persediaan-rendah.index');

    Route::get('/petugas/pemanggilan', [PetugasPemanggilanController::class, 'index'])
        ->middleware('role:PETUGAS')
        ->name('petugas.pemanggilan.index');

    Route::get(
        '/petugas/pemanggilan/{ambang}/pendonor/{pendonor}/pemberitahuan',
        [PetugasPemberitahuanController::class, 'create']
    )->middleware('role:PETUGAS')->name('petugas.pemberitahuan.create');

    Route::post(
        '/petugas/pemanggilan/{ambang}/pendonor/{pendonor}/pemberitahuan',
        [PetugasPemberitahuanController::class, 'store']
    )->middleware('role:PETUGAS')->name('petugas.pemberitahuan.store');

    Route::middleware('role:ADMIN')->group(function () {
        Route::get('/admin', [AdminDashboardController::class, 'index'])
            ->name('admin.home');
        Route::get('/admin/analitik', [AdminAnalitikController::class, 'index'])
            ->name('admin.analitik');

        Route::get('/admin/petugas', [AdminPetugasController::class, 'index'])
            ->name('admin.petugas.index');
        Route::get('/admin/petugas/create', [AdminPetugasController::class, 'create'])
            ->name('admin.petugas.create');
        Route::post('/admin/petugas', [AdminPetugasController::class, 'store'])
            ->name('admin.petugas.store');
        Route::get('/admin/petugas/{petugas}/edit', [AdminPetugasController::class, 'edit'])
            ->name('admin.petugas.edit');
        Route::put('/admin/petugas/{petugas}', [AdminPetugasController::class, 'update'])
            ->name('admin.petugas.update');
        Route::patch('/admin/petugas/{petugas}/nonaktifkan', [AdminPetugasController::class, 'deactivate'])
            ->name('admin.petugas.deactivate');
        Route::patch('/admin/petugas/{petugas}/aktifkan', [AdminPetugasController::class, 'activate'])
            ->name('admin.petugas.activate');

        Route::get('/admin/jadwal', [AdminJadwalController::class, 'index'])
            ->name('admin.jadwal.index');
        Route::get('/admin/jadwal/create', [AdminJadwalController::class, 'create'])
            ->name('admin.jadwal.create');
        Route::post('/admin/jadwal', [AdminJadwalController::class, 'store'])
            ->name('admin.jadwal.store');
        Route::get('/admin/jadwal/{jadwal}/edit', [AdminJadwalController::class, 'edit'])
            ->name('admin.jadwal.edit');
        Route::put('/admin/jadwal/{jadwal}', [AdminJadwalController::class, 'update'])
            ->name('admin.jadwal.update');
        Route::delete('/admin/jadwal/{jadwal}', [AdminJadwalController::class, 'destroy'])
            ->name('admin.jadwal.destroy');

        Route::get('/admin/pertanyaan', [AdminPertanyaanKuesionerController::class, 'index'])
            ->name('admin.pertanyaan.index');
        Route::get('/admin/pertanyaan/create', [AdminPertanyaanKuesionerController::class, 'create'])
            ->name('admin.pertanyaan.create');
        Route::post('/admin/pertanyaan', [AdminPertanyaanKuesionerController::class, 'store'])
            ->name('admin.pertanyaan.store');
        Route::get('/admin/pertanyaan/{pertanyaan}/edit', [AdminPertanyaanKuesionerController::class, 'edit'])
            ->name('admin.pertanyaan.edit');
        Route::put('/admin/pertanyaan/{pertanyaan}', [AdminPertanyaanKuesionerController::class, 'update'])
            ->name('admin.pertanyaan.update');
        Route::delete('/admin/pertanyaan/{pertanyaan}', [AdminPertanyaanKuesionerController::class, 'destroy'])
            ->name('admin.pertanyaan.destroy');

        Route::get('/admin/ambang', [AdminAmbangPersediaanController::class, 'index'])
            ->name('admin.ambang.index');
        Route::get('/admin/ambang/create', [AdminAmbangPersediaanController::class, 'create'])
            ->name('admin.ambang.create');
        Route::post('/admin/ambang', [AdminAmbangPersediaanController::class, 'store'])
            ->name('admin.ambang.store');
        Route::get('/admin/ambang/{ambang}/edit', [AdminAmbangPersediaanController::class, 'edit'])
            ->name('admin.ambang.edit');
        Route::put('/admin/ambang/{ambang}', [AdminAmbangPersediaanController::class, 'update'])
            ->name('admin.ambang.update');
    });
});
