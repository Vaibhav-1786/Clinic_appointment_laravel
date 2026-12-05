<?php

use App\Http\Controllers\PatientExtras\ConsentController;
use App\Http\Controllers\PatientExtras\DoctorSecondOpinionController;
use App\Http\Controllers\PatientExtras\InsuranceDocumentController;
use App\Http\Controllers\PatientExtras\SecondOpinionController;
use App\Http\Controllers\PatientExtras\SosController;
use App\Http\Controllers\PatientExtras\StaffSosController;
use App\Http\Controllers\PatientExtras\TimelineController;
use App\Http\Controllers\PatientExtras\VoiceMessageController;
use Illuminate\Support\Facades\Route;

/* Milestone 10 - advanced patient features. Included from web.php. Authorization = role middleware + ownership checks in services; writes are rate-limited. */
Route::middleware(['auth', 'auth.session', 'account.active'])->group(function () {
    // Shared, authorised streams (service decides: patient owner / appointment's doctor / clinic receptionist). Never public URLs.
    Route::get('voice-messages/{message}/audio', [VoiceMessageController::class, 'stream'])->whereNumber('message')->middleware('throttle:protected-records')->name('voice.stream');
    Route::get('insurance-documents/{document}/download', [InsuranceDocumentController::class, 'download'])->whereNumber('document')->middleware('throttle:protected-records')->name('insurance-docs.download');

    Route::middleware('role:patient')->prefix('patient')->name('patient.')->group(function () {
        Route::get('timeline', [TimelineController::class, 'index'])->name('timeline');

        Route::get('consents', [ConsentController::class, 'index'])->name('consents.index');
        Route::get('consents/create', [ConsentController::class, 'create'])->name('consents.create');
        Route::get('consents/{consent}', [ConsentController::class, 'show'])->whereNumber('consent')->name('consents.show');
        Route::middleware('throttle:patient-extras')->group(function () {
            Route::post('consents', [ConsentController::class, 'store'])->name('consents.store');
            Route::post('consents/{consent}/withdraw', [ConsentController::class, 'withdraw'])->whereNumber('consent')->name('consents.withdraw');
        });

        Route::get('second-opinions', [SecondOpinionController::class, 'index'])->name('second-opinions.index');
        Route::get('second-opinions/create', [SecondOpinionController::class, 'create'])->name('second-opinions.create');
        Route::get('second-opinions/{secondOpinion}', [SecondOpinionController::class, 'show'])->whereNumber('secondOpinion')->name('second-opinions.show');
        Route::middleware('throttle:patient-extras')->group(function () {
            Route::post('second-opinions', [SecondOpinionController::class, 'store'])->name('second-opinions.store');
            Route::post('second-opinions/{secondOpinion}/cancel', [SecondOpinionController::class, 'cancel'])->whereNumber('secondOpinion')->name('second-opinions.cancel');
        });

        Route::get('sos', [SosController::class, 'index'])->name('sos.index');
        Route::middleware('throttle:sos-actions')->group(function () {
            Route::post('sos', [SosController::class, 'store'])->name('sos.store');
            Route::post('sos/{sos}/cancel', [SosController::class, 'cancel'])->whereNumber('sos')->name('sos.cancel');
        });

        Route::get('voice-messages', [VoiceMessageController::class, 'index'])->name('voice.index');
        Route::post('voice-messages', [VoiceMessageController::class, 'store'])->middleware('throttle:voice-upload')->name('voice.store');
        Route::delete('voice-messages/{message}', [VoiceMessageController::class, 'destroy'])->whereNumber('message')->middleware('throttle:patient-extras')->name('voice.destroy');

        Route::get('insurance-documents', [InsuranceDocumentController::class, 'index'])->name('insurance-docs.index');
        Route::post('insurance-documents', [InsuranceDocumentController::class, 'store'])->middleware('throttle:patient-extras')->name('insurance-docs.store');
    });

    Route::middleware('role:doctor')->prefix('doctor')->name('doctor.')->group(function () {
        Route::get('second-opinions', [DoctorSecondOpinionController::class, 'index'])->name('second-opinions.index');
        Route::get('second-opinions/{secondOpinion}', [DoctorSecondOpinionController::class, 'show'])->whereNumber('secondOpinion')->middleware('throttle:protected-records')->name('second-opinions.show');
        Route::middleware('throttle:patient-extras')->group(function () {
            Route::post('second-opinions/{secondOpinion}/accept', [DoctorSecondOpinionController::class, 'accept'])->whereNumber('secondOpinion')->name('second-opinions.accept');
            Route::post('second-opinions/{secondOpinion}/decline', [DoctorSecondOpinionController::class, 'decline'])->whereNumber('secondOpinion')->name('second-opinions.decline');
            Route::post('second-opinions/{secondOpinion}/respond', [DoctorSecondOpinionController::class, 'respond'])->whereNumber('secondOpinion')->name('second-opinions.respond');
        });
        Route::get('voice-messages', [DoctorSecondOpinionController::class, 'voice'])->name('voice.index');
    });

    Route::middleware('role:receptionist')->prefix('receptionist')->name('receptionist.')->group(function () {
        Route::get('sos', [StaffSosController::class, 'index'])->name('sos.index');
        Route::middleware('throttle:sos-actions')->group(function () {
            Route::post('sos/{sos}/acknowledge', [StaffSosController::class, 'acknowledge'])->whereNumber('sos')->name('sos.acknowledge');
            Route::post('sos/{sos}/resolve', [StaffSosController::class, 'resolve'])->whereNumber('sos')->name('sos.resolve');
        });
        Route::get('patients/{patient}/insurance-documents', [InsuranceDocumentController::class, 'forPatient'])->whereNumber('patient')->name('insurance-docs.patient');
    });
});
