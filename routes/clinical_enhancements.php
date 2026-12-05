<?php

use App\Http\Controllers\Admin\MedicineCatalogueController;
use App\Http\Controllers\Doctor\CareChecklistController;
use App\Http\Controllers\Doctor\CrossClinicController;
use App\Http\Controllers\Doctor\PatientVisibleNoteController;
use App\Http\Controllers\Patient\RecordAccessController;
use App\Http\Controllers\Patient\VisitNotesController;
use App\Http\Controllers\Receptionist\ChecklistController as ReceptionistChecklistController;
use Illuminate\Support\Facades\Route;

/* Milestone 6 completion. Included from web.php. Authorization = role middleware + policies/services; writes are rate-limited; clinic comes from the session. */
Route::middleware(['auth', 'auth.session', 'account.active'])->group(function () {
    Route::middleware('role:doctor')->prefix('doctor')->name('doctor.')->group(function () {
        Route::get('cross-clinic', [CrossClinicController::class, 'index'])->name('cross-clinic.index');
        Route::get('cross-clinic/{consent}', [CrossClinicController::class, 'show'])->whereNumber('consent')->middleware('throttle:protected-records')->name('cross-clinic.show');

        Route::middleware('throttle:clinical-actions')->group(function () {
            Route::post('appointments/{appointment}/checklist', [CareChecklistController::class, 'store'])->whereNumber('appointment')->name('checklist.store');
            Route::put('checklist/{item}', [CareChecklistController::class, 'update'])->whereNumber('item')->name('checklist.update');
            Route::post('checklist/{item}/status', [CareChecklistController::class, 'status'])->whereNumber('item')->name('checklist.status');

            Route::put('appointments/{appointment}/patient-note', [PatientVisibleNoteController::class, 'save'])->whereNumber('appointment')->name('patient-notes.save');
            Route::post('patient-notes/{note}/publish', [PatientVisibleNoteController::class, 'publish'])->whereNumber('note')->name('patient-notes.publish');
            Route::post('patient-notes/{note}/withdraw', [PatientVisibleNoteController::class, 'withdraw'])->whereNumber('note')->name('patient-notes.withdraw');
        });
    });

    Route::middleware('role:receptionist')->prefix('receptionist')->name('receptionist.')->group(function () {
        Route::get('appointments/{appointment}/checklist', [ReceptionistChecklistController::class, 'show'])->whereNumber('appointment')->name('checklist.show');
        Route::post('checklist/{item}/status', [ReceptionistChecklistController::class, 'status'])->whereNumber('item')->middleware('throttle:clinical-actions')->name('checklist.status');
    });

    Route::middleware('role:patient')->prefix('patient')->name('patient.')->group(function () {
        Route::get('visit-notes', [VisitNotesController::class, 'index'])->name('visit-notes.index');
        Route::get('visit-notes/{note}', [VisitNotesController::class, 'show'])->whereNumber('note')->middleware('throttle:protected-records')->name('visit-notes.show');
        Route::get('record-access', [RecordAccessController::class, 'index'])->name('record-access');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('medicines', [MedicineCatalogueController::class, 'index'])->name('medicines.index');
        Route::get('medicines/create', [MedicineCatalogueController::class, 'create'])->name('medicines.create');
        Route::get('medicines/{medicine}', [MedicineCatalogueController::class, 'show'])->whereNumber('medicine')->name('medicines.show');
        Route::get('medicines/{medicine}/edit', [MedicineCatalogueController::class, 'edit'])->whereNumber('medicine')->name('medicines.edit');
        Route::middleware('throttle:clinical-actions')->group(function () {
            Route::post('medicines', [MedicineCatalogueController::class, 'store'])->name('medicines.store');
            Route::put('medicines/{medicine}', [MedicineCatalogueController::class, 'update'])->whereNumber('medicine')->name('medicines.update');
            Route::post('medicines/{medicine}/deactivate', [MedicineCatalogueController::class, 'deactivate'])->whereNumber('medicine')->name('medicines.deactivate');
            Route::post('medicines/{medicine}/reactivate', [MedicineCatalogueController::class, 'reactivate'])->whereNumber('medicine')->name('medicines.reactivate');
        });
    });
});
