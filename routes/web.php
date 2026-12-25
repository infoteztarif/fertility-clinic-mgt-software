<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IvfController;
use Illuminate\Support\Facades\Route;

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/logout', [AuthController::class, 'logout']);

// Protected Clinical Workstation Routes (Requires Login)
Route::middleware(['auth', 'active'])->group(function () {
    // Main View & Tabs (Dashboard)
    Route::get('/', [IvfController::class, 'index'])->name('ivf.home');

    // Settings & User Management CRUD
    Route::post('/settings/users', [IvfController::class, 'storeUser'])->name('ivf.users.store')->middleware('module:settings');
    Route::post('/settings/users/{id}/update', [IvfController::class, 'updateUser'])->name('ivf.users.update')->middleware('module:settings');
    Route::post('/settings/users/{id}/delete', [IvfController::class, 'deleteUser'])->name('ivf.users.delete')->middleware('module:settings');
    Route::post('/settings/password', [IvfController::class, 'updatePassword'])->name('ivf.users.password');
    Route::post('/settings/clinic', [IvfController::class, 'updateClinicSettings'])->name('ivf.settings.clinic')->middleware('module:settings');

    // Module 01: Leads CRUD
    Route::post('/leads', [IvfController::class, 'storeLead'])->name('ivf.leads.store')->middleware('module:leads');
    Route::post('/leads/{id}/update', [IvfController::class, 'updateLead'])->name('ivf.leads.update')->middleware('module:leads');
    Route::post('/leads/{id}/delete', [IvfController::class, 'deleteLead'])->name('ivf.leads.delete')->middleware('module:leads');

    // Couple & Workup CRUD
    Route::post('/couples', [IvfController::class, 'storeCouple'])->name('ivf.couples.store')->middleware('module:couples');
    Route::post('/couples/{id}/update', [IvfController::class, 'updateCoupleWorkup'])->name('ivf.couples.update')->middleware('module:couples');
    Route::post('/couples/{id}/delete', [IvfController::class, 'deleteCouple'])->name('ivf.couples.delete')->middleware('module:couples');
    Route::post('/couples/{id}/upload-consent', [IvfController::class, 'uploadConsentFile'])->name('ivf.couples.upload_consent')->middleware('module:couples');
    Route::get('/couples/{id}/consent-file', [IvfController::class, 'viewConsentFile'])->name('ivf.couples.view_consent_file')->middleware('module:couples');
    Route::post('/couples/{id}/remove-consent-file', [IvfController::class, 'removeConsentFile'])->name('ivf.couples.remove_consent_file')->middleware('module:couples');

    // Treatment Cycles & Folliculometry CRUD
    Route::post('/cycles', [IvfController::class, 'storeCycle'])->name('ivf.cycles.store')->middleware('module:cycles');
    Route::post('/cycles/{id}/update', [IvfController::class, 'updateCycle'])->name('ivf.cycles.update')->middleware('module:cycles');
    Route::post('/cycles/{id}/delete', [IvfController::class, 'deleteCycle'])->name('ivf.cycles.delete')->middleware('module:cycles');
    Route::post('/scans', [IvfController::class, 'storeFollicularScan'])->name('ivf.scans.store')->middleware('module:cycles');
    Route::post('/scans/{id}/update', [IvfController::class, 'updateFollicularScan'])->name('ivf.scans.update')->middleware('module:cycles');
    Route::post('/scans/{id}/delete', [IvfController::class, 'deleteFollicularScan'])->name('ivf.scans.delete')->middleware('module:cycles');

    // OPU & Embryology Lab CRUD
    Route::post('/lab', [IvfController::class, 'storeLabRecord'])->name('ivf.lab.store')->middleware('module:laboratory');
    Route::post('/lab/{id}/update', [IvfController::class, 'updateLabRecord'])->name('ivf.lab.update')->middleware('module:laboratory');
    Route::post('/lab/{id}/delete', [IvfController::class, 'deleteLabRecord'])->name('ivf.lab.delete')->middleware('module:laboratory');

    // Embryo Transfers CRUD
    Route::post('/transfers', [IvfController::class, 'storeTransfer'])->name('ivf.transfers.store')->middleware('module:transfers');
    Route::post('/transfers/{id}/update', [IvfController::class, 'updateTransfer'])->name('ivf.transfers.update')->middleware('module:transfers');
    Route::post('/transfers/{id}/delete', [IvfController::class, 'deleteTransfer'])->name('ivf.transfers.delete')->middleware('module:transfers');

    // Failure RCA & Re-attempts CRUD
    Route::post('/failures/rca', [IvfController::class, 'storeFailureRca'])->name('ivf.failures.store')->middleware('module:failures');
    Route::post('/failures/{id}/delete', [IvfController::class, 'deleteFailureRca'])->name('ivf.failures.delete')->middleware('module:failures');
    Route::post('/outcomes/{id}/update', [IvfController::class, 'updateOutcome'])->name('ivf.outcomes.update')->middleware('module:transfers,failures');
    Route::post('/reattempt', [IvfController::class, 'planReattempt'])->name('ivf.reattempt.store')->middleware('module:failures');

    // Antenatal Care (ANC) CRUD
    Route::post('/anc', [IvfController::class, 'storeAnc'])->name('ivf.anc.store')->middleware('module:antenatal');
    Route::post('/anc/{id}/update', [IvfController::class, 'updateAnc'])->name('ivf.anc.update')->middleware('module:antenatal');
    Route::post('/anc/{id}/delete', [IvfController::class, 'deleteAnc'])->name('ivf.anc.delete')->middleware('module:antenatal');

    // Module 11: Labor & Delivery CRUD
    Route::post('/deliveries', [IvfController::class, 'storeDelivery'])->name('ivf.deliveries.store')->middleware('module:deliveries');
    Route::post('/deliveries/{id}/update', [IvfController::class, 'updateDelivery'])->name('ivf.deliveries.update')->middleware('module:deliveries');
    Route::post('/deliveries/{id}/delete', [IvfController::class, 'deleteDelivery'])->name('ivf.deliveries.delete')->middleware('module:deliveries');

    // Module 12: Pediatrics & Vaccinations CRUD
    Route::post('/babies/{id}/update', [IvfController::class, 'updateBaby'])->name('ivf.babies.update')->middleware('module:pediatrics');
    Route::post('/vaccines', [IvfController::class, 'storeVaccine'])->name('ivf.vaccines.store')->middleware('module:pediatrics');
    Route::post('/vaccines/{id}/update', [IvfController::class, 'updateVaccine'])->name('ivf.vaccines.update_details')->middleware('module:pediatrics');
    Route::post('/vaccines/{id}/status', [IvfController::class, 'updateVaccineStatus'])->name('ivf.vaccines.update')->middleware('module:pediatrics');
    Route::post('/vaccines/{id}/delete', [IvfController::class, 'deleteVaccine'])->name('ivf.vaccines.delete')->middleware('module:pediatrics');

    // Module 13: Cryobank CRUD
    Route::post('/cryo', [IvfController::class, 'storeCryo'])->name('ivf.cryo.store')->middleware('module:cryobank');
    Route::post('/cryo/{id}/update', [IvfController::class, 'updateCryo'])->name('ivf.cryo.update')->middleware('module:cryobank');
    Route::post('/cryo/{id}/delete', [IvfController::class, 'deleteCryo'])->name('ivf.cryo.delete')->middleware('module:cryobank');
});
