<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BibController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\RacePackPairingController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RegistrationController::class, 'home']);
Route::inertia('/persuratan', 'Letters');
Route::get('/cek-tiket', [SubmissionController::class, 'check']);
Route::post('/cek-tiket', [SubmissionController::class, 'lookup'])->middleware('throttle:ticket_lookup');
Route::get('/pendaftaran/{id}', [SubmissionController::class, 'receipt'])->whereUuid('id');
Route::get('/daftar', [RegistrationController::class, 'form'])->middleware('public.admission');
Route::get('/instansi', [InstitutionController::class, 'options'])->middleware('throttle:120,1');
Route::get('/wilayah/{level}/{parent?}', [RegionController::class, 'index'])->middleware('throttle:regions');
Route::get('/undangan/{token}', [InvitationController::class, 'enter'])->where('token', '[a-f0-9]{64}')->middleware('throttle:reservation');
Route::get('/daftar-undangan', [RegistrationController::class, 'form'])->name('registration.invitation');
Route::post('/reservasi-undangan', [RegistrationController::class, 'reserve'])->name('registration.invitation.reserve')->middleware('throttle:reservation');
Route::post('/reservasi', [RegistrationController::class, 'reserve'])->middleware(['public.admission', 'throttle:reservation']);
Route::post('/reservasi/{id}/konfirmasi', [RegistrationController::class, 'confirm'])->middleware('throttle:confirmation');
Route::delete('/reservasi/{id}', [RegistrationController::class, 'cancel'])->middleware('throttle:60,1');
Route::get('/tiket/{access}', [TicketController::class, 'show'])->middleware('throttle:120,1');
Route::get('/tiket/{access}/qr', [TicketController::class, 'qr'])->middleware('throttle:120,1');
Route::get('/tiket/{access}/gambar', [TicketController::class, 'image'])->middleware('throttle:60,1');
Route::get('/tiket/{access}/unduh', [TicketController::class, 'download'])->middleware('throttle:60,1');
Route::get('/masuk', [AuthController::class, 'form'])->name('login')->middleware('guest');
Route::post('/masuk', [AuthController::class, 'login'])->middleware(['guest', 'throttle:login']);
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth');
Route::get('/akun', [AccountController::class, 'show'])->middleware(['auth', 'staff:admin,race_pack,booth']);
Route::put('/akun', [AccountController::class, 'update'])->middleware(['auth', 'staff:admin,race_pack,booth', 'throttle:10,1']);
Route::get('/panel', [AdminController::class, 'panel'])->middleware(['auth', 'staff:admin,race_pack,booth']);
foreach (config('admin.pages') as $section => $page) {
    if (! in_array($section, ['summary', 'reviews', 'institution_directory'])) {
        Route::get($page['path'], [AdminController::class, 'panel'])
            ->middleware(['auth', 'staff:admin'])->defaults('section', $section);
    }
}
Route::middleware(['auth', 'staff:admin'])->prefix('admin')->group(function () {
    Route::get('/master-instansi', [InstitutionController::class, 'index']);
    Route::get('/master-instansi/pilihan', [InstitutionController::class, 'reportOptions'])->middleware('throttle:120,1');
    Route::get('/master-instansi/template', [InstitutionController::class, 'template']);
    Route::post('/master-instansi', [InstitutionController::class, 'save']);
    Route::put('/master-instansi/{id}', [InstitutionController::class, 'save'])->whereNumber('id');
    Route::delete('/master-instansi/{id}', [InstitutionController::class, 'delete'])->whereNumber('id');
    Route::post('/master-instansi/pratinjau', [InstitutionController::class, 'preview'])->middleware('throttle:10,1');
    Route::delete('/master-instansi/pratinjau', [InstitutionController::class, 'cancelPreview']);
    Route::post('/master-instansi/impor', [InstitutionController::class, 'commit']);
    Route::get('/validasi', [SubmissionController::class, 'index']);
    Route::get('/detail-validasi/{id}', [SubmissionController::class, 'detailPage'])->whereUuid('id');
    Route::get('/validasi/{id}/surat-wali', [SubmissionController::class, 'guardianConsent'])->whereUuid('id');
    Route::get('/validasi/{id}', [SubmissionController::class, 'detail'])->whereUuid('id');
    Route::post('/validasi/{id}', [SubmissionController::class, 'decide'])->whereUuid('id');
    Route::put('/bib-prefix', [BibController::class, 'prefixes']);
    Route::get('/undangan-peserta/{id}', [BibController::class, 'draft'])->whereNumber('id');
    Route::post('/undangan-peserta', [BibController::class, 'saveDraft']);
    Route::put('/undangan-peserta/{id}', [BibController::class, 'saveDraft'])->whereNumber('id');
    Route::post('/undangan-peserta/{id}/batalkan', [BibController::class, 'cancelDraft'])->whereNumber('id');
    Route::post('/undangan', [InvitationController::class, 'save']);
    Route::put('/undangan/{id}', [InvitationController::class, 'save'])->whereNumber('id');
    Route::get('/undangan/{id}/tautan', [InvitationController::class, 'link'])->whereNumber('id');
    Route::post('/undangan/{id}/tautan', [InvitationController::class, 'rotate'])->whereNumber('id');
    Route::put('/informasi', [AdminController::class, 'settings']);
    Route::put('/faq', [AdminController::class, 'faqs']);
    Route::post('/data/{resource}', [AdminController::class, 'save']);
    Route::put('/data/{resource}/{id}', [AdminController::class, 'save']);
    Route::delete('/data/{resource}/{id}', [AdminController::class, 'delete']);
    Route::get('/peserta', [AdminController::class, 'tickets']);
    Route::get('/peserta-ekspor', [AdminController::class, 'export']);
    Route::get('/detail-peserta/{id}', [AdminController::class, 'detailPage'])->whereUuid('id');
    Route::get('/peserta/{id}/ambil-race-pack', [OperationsController::class, 'manualRacePack'])->whereUuid('id')->middleware('throttle:180,1');
    Route::post('/peserta/{id}/ambil-race-pack', [OperationsController::class, 'collect'])->whereUuid('id')->middleware('throttle:180,1');
    Route::post('/peserta/{id}/batalkan', [AdminController::class, 'cancelTicket'])->whereUuid('id');
    Route::get('/peserta/{id}', [AdminController::class, 'detail']);
    Route::post('/race-pack/{id}/koreksi', [OperationsController::class, 'correct']);
    Route::post('/booth/{id}/display', [AdminController::class, 'rotateDisplay']);
});
Route::middleware(['auth', 'staff:admin,race_pack'])->prefix('petugas')->group(function () {
    Route::get('/race-pack/dashboard', [OperationsController::class, 'dashboard'])->middleware('throttle:120,1');
    Route::get('/race-pack/peserta/{id}', [OperationsController::class, 'racePackDetail'])->whereUuid('id')->middleware('throttle:120,1');
    Route::get('/race-pack', [OperationsController::class, 'racePack']);
    Route::post('/race-pack/scan', [OperationsController::class, 'scan'])->middleware('throttle:180,1');
    Route::post('/race-pack/konfirmasi', [OperationsController::class, 'collect'])->middleware('throttle:180,1');
    Route::prefix('race-pack/pasangan')->group(function () {
        Route::post('/', [RacePackPairingController::class, 'create'])->middleware('throttle:race-pack-pair-code');
        Route::post('/gabung', [RacePackPairingController::class, 'join'])->middleware('throttle:race-pack-pair-code');
        Route::get('/{pair}', [RacePackPairingController::class, 'show'])->whereUuid('pair')->middleware('throttle:race-pack-pair-state');
        Route::post('/{pair}/scan', [RacePackPairingController::class, 'scan'])->whereUuid('pair')->middleware('throttle:180,1');
        Route::post('/{pair}/konfirmasi', [RacePackPairingController::class, 'confirm'])->whereUuid('pair')->middleware('throttle:180,1');
        Route::post('/{pair}/lewati', [RacePackPairingController::class, 'skip'])->whereUuid('pair')->middleware('throttle:180,1');
        Route::delete('/{pair}', [RacePackPairingController::class, 'disconnect'])->whereUuid('pair')->middleware('throttle:180,1');
    });
});
Route::middleware(['auth', 'staff:admin,booth'])->prefix('petugas')->group(function () {
    Route::get('/booth', [OperationsController::class, 'booths']);
    Route::get('/booth/{id}/state', [OperationsController::class, 'state']);
    Route::post('/booth/{id}/antrean', [OperationsController::class, 'enqueue'])->middleware('throttle:180,1');
    Route::post('/booth/{id}/kontrol', [OperationsController::class, 'control']);
});
Route::get('/display/{token}', [OperationsController::class, 'display']);
Route::get('/display/{token}/state', [OperationsController::class, 'displayState'])->middleware('throttle:display');
