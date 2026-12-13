<?php

use App\Http\Controllers\Video\VideoCallController;

use App\Http\Controllers\Auth\AccountSecurityController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Auth\IdRecoveryController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AppointmentSlotController;
use App\Http\Controllers\ClinicController;
use App\Http\Controllers\Clinical\VitalsController as ClinicalVitalsController;
use App\Http\Controllers\Doctor\ConsultationController as DoctorConsultationController;
use App\Http\Controllers\Doctor\ConsultationNoteController as DoctorNoteController;
use App\Http\Controllers\Doctor\DiagnosisController as DoctorDiagnosisController;
use App\Http\Controllers\Doctor\PrescriptionController as DoctorPrescriptionController;
use App\Http\Controllers\Patient\HealthRecordsController as PatientHealthRecordsController;
use App\Http\Controllers\PrescriptionViewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Doctor\AppointmentController as DoctorAppointmentController;
use App\Http\Controllers\Doctor\ScheduleController as DoctorScheduleController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\Patient\AppointmentController as PatientAppointmentController;
use App\Http\Controllers\Patient\FamilyController as PatientFamilyController;
use App\Http\Controllers\Patient\ProfileController as PatientProfileController;
use App\Http\Controllers\Patient\WaitlistController as PatientWaitlistController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\Receptionist\AppointmentController as ReceptionistAppointmentController;
use App\Http\Controllers\Receptionist\HolidayController as ReceptionistHolidayController;
use App\Http\Controllers\Receptionist\PhoneBookingController as ReceptionistPhoneBookingController;
use App\Http\Controllers\Receptionist\QueueController as ReceptionistQueueController;
use App\Http\Controllers\Receptionist\RequestController as ReceptionistRequestController;
use App\Http\Controllers\Receptionist\WaitlistController as ReceptionistWaitlistController;
use App\Http\Controllers\Admin\ClinicManagementController as AdminClinicController;
use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Admin\DoctorVerificationController as AdminDoctorVerificationController;
use App\Http\Controllers\Doctor\QrProfileController as DoctorQrProfileController;
use App\Http\Controllers\Doctor\VerificationStatusController as DoctorVerificationStatusController;
use App\Http\Controllers\PublicDoctorProfileController;
use App\Http\Controllers\Admin\DoctorOnboardingController as AdminDoctorOnboardingController;
use App\Http\Controllers\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Admin\AlertController as AdminAlertController;
use App\Http\Controllers\Doctor\QueueController as DoctorQueueController;
use App\Http\Controllers\Doctor\ReceptionistAssignmentController as DoctorReceptionistController;
use App\Http\Controllers\Patient\AcknowledgeController as PatientAcknowledgeController;
use App\Http\Controllers\Patient\QueueController as PatientQueueController;
use App\Http\Controllers\Receptionist\OpdController as ReceptionistOpdController;
use App\Http\Controllers\Shared\NotificationCentreController;
use App\Http\Controllers\Staff\ReminderController as StaffReminderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ClinicConnect browser routes (session auth + CSRF on every state-changing request)
|--------------------------------------------------------------------------
*/

// ---- Public ---------------------------------------------------------------
Route::get('/', HomeController::class)->name('home');

Route::middleware('throttle:locations')->prefix('locations')->name('locations.')->group(function () {
    Route::get('cities', [LocationController::class, 'cities'])->name('cities');
    Route::get('areas', [LocationController::class, 'areas'])->name('areas');
});

// Public clinic discovery (State -> City -> Area). Public columns only; see ClinicDiscoveryService.
Route::middleware('throttle:discovery')->prefix('clinics')->name('clinics.')->group(function () {
    Route::get('/', [ClinicController::class, 'index'])->name('index');
    Route::get('{clinic}', [ClinicController::class, 'show'])->whereNumber('clinic')->name('show');
});

// Public doctor profile, reached from the doctor's QR code. Token = 48 hex chars; anything else, or a disabled/unavailable profile, is a plain 404.
Route::get('d/{token}', PublicDoctorProfileController::class)->where('token', '[a-f0-9]{48}')->middleware('throttle:60,1')->name('public.doctor');

// ---- Language (Milestone 11): guests and signed-in users; only supported locales are accepted ----
Route::get('language', [LocaleController::class, 'show'])->name('locale.show');
Route::post('language', [LocaleController::class, 'update'])->middleware('throttle:locale-change')->name('locale.update');

// ---- Guests only: authentication ---------------------------------------------
Route::middleware('guest')->group(function () {
    // The role-selection page no longer exists. /login is kept only so old bookmarks and role-less redirects still land somewhere
    // useful: it forwards to the patient login. Each role has its own direct URL below.
    Route::get('login', fn () => redirect()->route('login.show', 'patient'))->name('login');
    Route::get('login/{role}', [LoginController::class, 'show'])
        ->whereIn('role', ['patient', 'doctor', 'receptionist', 'admin'])->name('login.show');

    Route::middleware('throttle:login')->group(function () {
        Route::post('login/patient', [LoginController::class, 'patient'])->name('login.patient');
        Route::post('login/doctor', [LoginController::class, 'doctor'])->name('login.doctor');
        Route::post('login/receptionist', [LoginController::class, 'receptionist'])->name('login.receptionist');
        Route::post('login/admin', [LoginController::class, 'admin'])->name('login.admin');
        Route::post('auth/google', [GoogleLoginController::class, 'store'])->name('login.google');
    });

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');

    Route::get('two-factor', [TwoFactorChallengeController::class, 'show'])->name('2fa.challenge');
    Route::middleware('throttle:otp')->group(function () {
        Route::post('two-factor', [TwoFactorChallengeController::class, 'verify'])->name('2fa.verify');
        Route::post('two-factor/resend', [TwoFactorChallengeController::class, 'resend'])->name('2fa.resend');
    });

    Route::get('forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:password-reset')->name('password.update');
});

// ---- ID recovery (Milestone 11): Doctor ID / Receptionist ID / Clinic ID. Separate from password reset; links are single-use and expire. ----
Route::middleware('guest')->group(function () {
    Route::get('forgot-{kind}-id', [IdRecoveryController::class, 'create'])->whereIn('kind', ['doctor', 'receptionist', 'clinic'])->name('recovery.request');
    Route::post('forgot-{kind}-id', [IdRecoveryController::class, 'store'])->whereIn('kind', ['doctor', 'receptionist', 'clinic'])->middleware('throttle:id-recovery')->name('recovery.send');
});
Route::middleware('throttle:id-recovery-use')->group(function () {
    Route::get('recover-id/{token}', [IdRecoveryController::class, 'show'])->where('token', '[A-Za-z0-9_-]+')->name('recovery.show');
    Route::post('recover-id/{token}', [IdRecoveryController::class, 'reveal'])->where('token', '[A-Za-z0-9_-]+')->name('recovery.reveal');
});

// ---- Authenticated (any role) -------------------------------------------------
Route::middleware(['auth', 'auth.session', 'account.active'])->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('account/security', [AccountSecurityController::class, 'show'])->name('account.security');
    Route::post('account/theme', [\App\Http\Controllers\ThemeController::class, 'update'])->middleware('throttle:locale-change')->name('account.theme');
    Route::post('account/password', [AccountSecurityController::class, 'changePassword'])->middleware('throttle:password-change')->name('account.password');
    Route::post('account/two-factor', [AccountSecurityController::class, 'toggleTwoFactor'])->middleware('throttle:password-change')->name('account.two-factor');

    // ---- Notification centre (Milestone 8): every role; rows are always looked up from the signed-in user's own notifications ----
    Route::middleware('throttle:notification-actions')->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationCentreController::class, 'index'])->name('index');
        Route::get('counts', [NotificationCentreController::class, 'counts'])->name('counts');
        Route::get('preferences', [NotificationCentreController::class, 'preferences'])->name('preferences');
        Route::put('preferences', [NotificationCentreController::class, 'updatePreferences'])->name('preferences.update');
        Route::post('read-all', [NotificationCentreController::class, 'readAll'])->name('read-all');
        Route::get('{notification}', [NotificationCentreController::class, 'show'])->whereNumber('notification')->name('show');
        Route::post('{notification}/read', [NotificationCentreController::class, 'read'])->whereNumber('notification')->name('read');
        Route::post('{notification}/unread', [NotificationCentreController::class, 'unread'])->whereNumber('notification')->name('unread');
        Route::post('{notification}/archive', [NotificationCentreController::class, 'archive'])->whereNumber('notification')->name('archive');
    });

    // Resource-level authorization (PatientPolicy) decides who may open which patient.
    Route::get('patients/{patient}', [PatientController::class, 'show'])->whereNumber('patient')->name('patients.show');

    // ---- Clinical (Milestone 6): prescriptions can be opened by patient / doctor / receptionist; PrescriptionPolicy decides, admin is always denied ----
    Route::get('prescriptions/{prescription}', [PrescriptionViewController::class, 'show'])->whereNumber('prescription')->name('prescriptions.show');
    Route::get('prescriptions/{prescription}/print', [PrescriptionViewController::class, 'print'])->whereNumber('prescription')->name('prescriptions.print');

    // ---- Appointments: shared look-ups and detail pages (authorization = policies / per-role checks) ----
    // Video consultations (Milestone 11): patient and the appointment's doctor only; every call is re-authorised in VideoCallService.
    Route::middleware('throttle:video')->prefix('consultations/{appointment}/video')->whereNumber('appointment')->name('video.')->group(function () {
        Route::get('/', [VideoCallController::class, 'room'])->name('room');
        Route::get('status', [VideoCallController::class, 'status'])->name('status');
        Route::post('join', [VideoCallController::class, 'join'])->name('join');
        Route::post('signal', [VideoCallController::class, 'signal'])->name('signal');
        Route::get('signals', [VideoCallController::class, 'signals'])->name('signals');
        Route::post('leave', [VideoCallController::class, 'leave'])->name('leave');
        Route::post('end', [VideoCallController::class, 'end'])->name('end');
    });

    Route::middleware('throttle:appointment-lookups')->prefix('appointments')->name('appointments.')->group(function () {
        Route::get('slots', [AppointmentSlotController::class, 'slots'])->name('slots');
        Route::get('doctors', [AppointmentSlotController::class, 'doctors'])->name('doctors');
        Route::get('clinics', [AppointmentSlotController::class, 'clinics'])->name('clinics');
    });
    Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->whereNumber('appointment')->name('appointments.show');
    Route::get('appointments/{appointment}/slip', [AppointmentController::class, 'slip'])->whereNumber('appointment')->name('appointments.slip');

    // ---- Role areas -----------------------------------------------------------
    Route::middleware('role:patient')->prefix('patient')->name('patient.')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'patient'])->name('dashboard');

        // First-time Terms of Service & Privacy Notice consent for newly registered patients (enforced by EnsurePatientTermsAccepted).
        Route::get('terms', [RegisterController::class, 'terms'])->name('terms.show');
        Route::post('terms', [RegisterController::class, 'acceptTerms'])->middleware('throttle:appointment-actions')->name('terms.accept');

        Route::get('appointments', [PatientAppointmentController::class, 'index'])->name('appointments.index');
        Route::get('appointments/book', [PatientAppointmentController::class, 'create'])->middleware('patient.city')->name('appointments.create');
        Route::post('appointments/request', [PatientAppointmentController::class, 'storeRequest'])->middleware(['patient.city', 'throttle:appointment-actions'])->name('appointments.request');
        Route::post('appointments/{appointment}/cancel', [PatientAppointmentController::class, 'cancel'])->whereNumber('appointment')->middleware('throttle:appointment-actions')->name('appointments.cancel');
        Route::post('appointments/{appointment}/reschedule', [PatientAppointmentController::class, 'reschedule'])->whereNumber('appointment')->middleware('throttle:appointment-actions')->name('appointments.reschedule');
        Route::post('requests/{appointmentRequest}/cancel', [PatientAppointmentController::class, 'cancelRequest'])->whereNumber('appointmentRequest')->middleware('throttle:appointment-actions')->name('requests.cancel');

        // Profile (own record only: no id in the URL)
        Route::get('profile', [PatientProfileController::class, 'show'])->name('profile.show');
        Route::get('profile/edit', [PatientProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [PatientProfileController::class, 'update'])->middleware('throttle:appointment-actions')->name('profile.update');

        // Family members (soft delete only)
        Route::get('family', [PatientFamilyController::class, 'index'])->name('family.index');
        Route::get('family/create', [PatientFamilyController::class, 'create'])->name('family.create');
        Route::post('family', [PatientFamilyController::class, 'store'])->middleware('throttle:appointment-actions')->name('family.store');
        Route::get('family/{member}', [PatientFamilyController::class, 'show'])->whereNumber('member')->name('family.show');
        Route::get('family/{member}/edit', [PatientFamilyController::class, 'edit'])->whereNumber('member')->name('family.edit');
        Route::put('family/{member}', [PatientFamilyController::class, 'update'])->whereNumber('member')->middleware('throttle:appointment-actions')->name('family.update');
        Route::delete('family/{member}', [PatientFamilyController::class, 'destroy'])->whereNumber('member')->middleware('throttle:appointment-actions')->name('family.destroy');


        // Health records (own data only; no id in the URL)
        Route::get('records', [PatientHealthRecordsController::class, 'index'])->name('records.index');
        Route::post('records/vitals', [PatientHealthRecordsController::class, 'storeVitals'])->middleware('throttle:clinical-actions')->name('records.vitals');

        // Queue status (own token only) and attendance confirmation (Milestone 8)
        Route::get('queue', [PatientQueueController::class, 'index'])->name('queue');
        Route::get('queue/status', [PatientQueueController::class, 'status'])->middleware('throttle:appointment-lookups')->name('queue.status');
        Route::post('appointments/{appointment}/confirm-attendance', [PatientAcknowledgeController::class, 'store'])->whereNumber('appointment')->middleware('throttle:appointment-actions')->name('appointments.acknowledge');

        Route::get('waitlist', [PatientWaitlistController::class, 'index'])->name('waitlist.index');
        Route::post('waitlist', [PatientWaitlistController::class, 'store'])->middleware(['patient.city', 'throttle:appointment-actions'])->name('waitlist.store');
        Route::post('waitlist/{entry}/cancel', [PatientWaitlistController::class, 'cancel'])->whereNumber('entry')->name('waitlist.cancel');
        Route::post('waitlist/{entry}/claim', [PatientWaitlistController::class, 'claim'])->whereNumber('entry')->middleware('throttle:appointment-actions')->name('waitlist.claim');
    });
    Route::middleware('role:doctor')->prefix('doctor')->name('doctor.')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'doctor'])->name('dashboard');
        // Consultation fee: the doctor's own, single, global fee (see docs/FEE_AND_CITY_ENHANCEMENTS.md). No id in the URL or the form.
        // QR profile + own verification status (no id in the URL: always the signed-in doctor)
        Route::get('qr', [DoctorQrProfileController::class, 'show'])->name('qr.show');
        Route::get('qr/image', [DoctorQrProfileController::class, 'image'])->middleware('throttle:60,1')->name('qr.image');
        Route::post('qr/regenerate', [DoctorQrProfileController::class, 'regenerate'])->middleware('throttle:appointment-actions')->name('qr.regenerate');
        Route::post('qr/toggle', [DoctorQrProfileController::class, 'toggle'])->middleware('throttle:appointment-actions')->name('qr.toggle');
        Route::get('verification', [DoctorVerificationStatusController::class, 'show'])->name('verification.show');
        Route::put('consultation-fee', [\App\Http\Controllers\Doctor\ConsultationFeeController::class, 'update'])->middleware('throttle:appointment-actions')->name('fee.update');

        Route::get('appointments', [DoctorAppointmentController::class, 'index'])->name('appointments.index');
        Route::post('appointments/{appointment}/status', [DoctorAppointmentController::class, 'status'])->whereNumber('appointment')->middleware('throttle:appointment-actions')->name('appointments.status');

        // Clinical core (Milestone 6)
        Route::get('appointments/{appointment}/consultation', [DoctorConsultationController::class, 'show'])->whereNumber('appointment')->name('consultation.show');
        Route::get('medicines/search', [DoctorConsultationController::class, 'medicineSearch'])->middleware('throttle:patient-search')->name('medicines.search');
        Route::get('patients/{patient}/history', [DoctorConsultationController::class, 'patientHistory'])->whereNumber('patient')->name('patients.history');
        Route::middleware('throttle:clinical-actions')->group(function () {
            Route::post('appointments/{appointment}/vitals', [ClinicalVitalsController::class, 'store'])->whereNumber('appointment')->name('vitals.store');
            Route::post('appointments/{appointment}/diagnoses', [DoctorDiagnosisController::class, 'store'])->whereNumber('appointment')->name('diagnoses.store');
            Route::put('diagnoses/{diagnosis}', [DoctorDiagnosisController::class, 'update'])->whereNumber('diagnosis')->name('diagnoses.update');
            Route::delete('diagnoses/{diagnosis}', [DoctorDiagnosisController::class, 'destroy'])->whereNumber('diagnosis')->name('diagnoses.destroy');

            Route::post('appointments/{appointment}/prescriptions', [DoctorPrescriptionController::class, 'store'])->whereNumber('appointment')->name('prescriptions.store');
            Route::put('prescriptions/{prescription}', [DoctorPrescriptionController::class, 'updateHeader'])->whereNumber('prescription')->name('prescriptions.update');
            Route::post('prescriptions/{prescription}/items', [DoctorPrescriptionController::class, 'addItem'])->whereNumber('prescription')->name('prescriptions.items.store');
            Route::delete('prescriptions/{prescription}/items/{item}', [DoctorPrescriptionController::class, 'removeItem'])->whereNumber(['prescription', 'item'])->name('prescriptions.items.destroy');
            Route::delete('prescriptions/{prescription}', [DoctorPrescriptionController::class, 'discard'])->whereNumber('prescription')->name('prescriptions.discard');
            Route::post('prescriptions/{prescription}/finalize', [DoctorPrescriptionController::class, 'finalize'])->whereNumber('prescription')->name('prescriptions.finalize');
            Route::post('prescriptions/{prescription}/cancel', [DoctorPrescriptionController::class, 'cancel'])->whereNumber('prescription')->name('prescriptions.cancel');

            Route::put('appointments/{appointment}/note', [DoctorNoteController::class, 'save'])->whereNumber('appointment')->name('notes.save');
            // The single final action of the consultation page (MARK AS COMPLETE): saves the pending note, finalizes the draft prescription and completes the appointment in one transaction.
            Route::put('appointments/{appointment}/complete', [DoctorConsultationController::class, 'complete'])->whereNumber('appointment')->name('consultation.complete');
            Route::post('notes/{note}/sign', [DoctorNoteController::class, 'sign'])->whereNumber('note')->name('notes.sign');
            Route::post('notes/{note}/addenda', [DoctorNoteController::class, 'addendum'])->whereNumber('note')->name('notes.addenda');
            Route::post('note-templates', [DoctorNoteController::class, 'storeTemplate'])->name('templates.store');
            Route::delete('note-templates/{template}', [DoctorNoteController::class, 'destroyTemplate'])->whereNumber('template')->name('templates.destroy');
        });

        // OPD queue and reminders (Milestone 8)
        Route::get('queue', [DoctorQueueController::class, 'index'])->name('queue');
        Route::get('queue/board', [DoctorQueueController::class, 'board'])->middleware('throttle:appointment-lookups')->name('queue.board');
        Route::middleware('throttle:opd-actions')->group(function () {
            Route::post('queue/call-next', [DoctorQueueController::class, 'callNext'])->name('queue.call-next');
            Route::post('queue/{entry}/status', [DoctorQueueController::class, 'transition'])->whereNumber('entry')->name('queue.status');
            Route::post('queue/{entry}/priority', [DoctorQueueController::class, 'priority'])->whereNumber('entry')->name('queue.priority');
        });
        Route::get('reminders', [StaffReminderController::class, 'index'])->name('reminders.index');

        Route::get('schedule', [DoctorScheduleController::class, 'show'])->name('schedule.show');
        Route::post('schedule/windows', [DoctorScheduleController::class, 'storeWindow'])->name('schedule.windows.store');
        Route::delete('schedule/windows/{window}', [DoctorScheduleController::class, 'destroyWindow'])->whereNumber('window')->name('schedule.windows.destroy');
        Route::post('schedule/breaks', [DoctorScheduleController::class, 'storeBreak'])->name('schedule.breaks.store');
        Route::delete('schedule/breaks/{doctorBreak}', [DoctorScheduleController::class, 'destroyBreak'])->whereNumber('doctorBreak')->name('schedule.breaks.destroy');
        Route::post('schedule/leaves', [DoctorScheduleController::class, 'storeLeave'])->name('schedule.leaves.store');
        Route::delete('schedule/leaves/{leave}', [DoctorScheduleController::class, 'destroyLeave'])->whereNumber('leave')->name('schedule.leaves.destroy');
        Route::put('schedule/duration', [DoctorScheduleController::class, 'updateDuration'])->name('schedule.duration');

        // Receptionist assignment: link receptionists of the current clinic to this doctor.
        // Refused by the backend (clinic.workflow:receptionist) when the doctor's clinic is configured as "no receptionist".
        Route::middleware('clinic.workflow:receptionist')->group(function () {
            Route::get('receptionists', [DoctorReceptionistController::class, 'index'])->name('receptionists.index');
            Route::middleware('throttle:appointment-actions')->group(function () {
                Route::post('receptionists', [DoctorReceptionistController::class, 'store'])->name('receptionists.store');
                Route::post('receptionists/{receptionist}/assign', [DoctorReceptionistController::class, 'assign'])->whereNumber('receptionist')->name('receptionists.assign');
                Route::delete('receptionists/{receptionist}', [DoctorReceptionistController::class, 'revoke'])->whereNumber('receptionist')->name('receptionists.revoke');
            });
        });

        // Clinic setting: "Does your clinic require a receptionist?"
        Route::get('settings', [\App\Http\Controllers\Doctor\ClinicSettingsController::class, 'show'])->name('settings.show');
        Route::put('settings/receptionist', [\App\Http\Controllers\Doctor\ClinicSettingsController::class, 'update'])->middleware('throttle:appointment-actions')->name('settings.receptionist');
    });
    Route::middleware('role:receptionist')->prefix('receptionist')->name('receptionist.')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'receptionist'])->name('dashboard');

        Route::get('requests', [ReceptionistRequestController::class, 'index'])->name('requests.index');
        Route::middleware('throttle:appointment-actions')->group(function () {
            Route::post('requests/{appointmentRequest}/approve', [ReceptionistRequestController::class, 'approve'])->whereNumber('appointmentRequest')->name('requests.approve');
            Route::post('requests/{appointmentRequest}/reject', [ReceptionistRequestController::class, 'reject'])->whereNumber('appointmentRequest')->name('requests.reject');
            Route::post('requests/{appointmentRequest}/reschedule', [ReceptionistRequestController::class, 'reschedule'])->whereNumber('appointmentRequest')->name('requests.reschedule');
            Route::post('requests/{appointmentRequest}/cancel', [ReceptionistRequestController::class, 'cancel'])->whereNumber('appointmentRequest')->name('requests.cancel');

            Route::post('appointments/{appointment}/status', [ReceptionistAppointmentController::class, 'status'])->whereNumber('appointment')->name('appointments.status');
            Route::post('appointments/{appointment}/cancel', [ReceptionistAppointmentController::class, 'cancel'])->whereNumber('appointment')->name('appointments.cancel');
            Route::post('appointments/{appointment}/reschedule', [ReceptionistAppointmentController::class, 'reschedule'])->whereNumber('appointment')->name('appointments.reschedule');
            Route::post('waitlist/{entry}/notify', [ReceptionistWaitlistController::class, 'notify'])->whereNumber('entry')->name('waitlist.notify');
        });
        Route::get('appointments', [ReceptionistAppointmentController::class, 'index'])->name('appointments.index');
        Route::get('queue', [ReceptionistQueueController::class, 'index'])->name('queue');

        // OPD tokens, walk-ins and reminders (Milestone 8)
        Route::get('opd/board', [ReceptionistQueueController::class, 'board'])->middleware('throttle:appointment-lookups')->name('opd.board');
        Route::get('opd/walk-in', [ReceptionistOpdController::class, 'walkIn'])->name('opd.walk-in');
        Route::get('opd/{entry}', [ReceptionistOpdController::class, 'show'])->whereNumber('entry')->name('opd.show');
        Route::get('opd/{entry}/slip', [ReceptionistOpdController::class, 'slip'])->whereNumber('entry')->name('opd.slip');
        Route::middleware('throttle:opd-actions')->group(function () {
            Route::post('opd/walk-in', [ReceptionistOpdController::class, 'store'])->name('opd.walk-in.store');
            Route::post('opd/check-in/{appointment}', [ReceptionistOpdController::class, 'checkIn'])->whereNumber('appointment')->name('opd.check-in');
            Route::post('opd/{entry}/status', [ReceptionistOpdController::class, 'transition'])->whereNumber('entry')->name('opd.status');
            Route::post('opd/{entry}/priority', [ReceptionistOpdController::class, 'priority'])->whereNumber('entry')->name('opd.priority');
            Route::post('opd/{entry}/resolve', [ReceptionistOpdController::class, 'resolve'])->whereNumber('entry')->name('opd.resolve');
        });
        Route::get('reminders', [StaffReminderController::class, 'index'])->name('reminders.index');
        Route::post('reminders/{reminder}/task', [StaffReminderController::class, 'updateTask'])->whereNumber('reminder')->middleware('throttle:appointment-actions')->name('reminders.task');
        Route::post('reminders/{reminder}/retry', [StaffReminderController::class, 'retry'])->whereNumber('reminder')->middleware('throttle:appointment-actions')->name('reminders.retry');
        Route::get('waitlist', [ReceptionistWaitlistController::class, 'index'])->name('waitlist.index');

        // Receptionist-initiated (phone / in-person) booking
        Route::get('book', [ReceptionistPhoneBookingController::class, 'create'])->name('book.create');
        Route::post('book', [ReceptionistPhoneBookingController::class, 'store'])->middleware('throttle:appointment-actions')->name('book.store');
        Route::post('patients', [ReceptionistPhoneBookingController::class, 'registerPatient'])->middleware('throttle:appointment-actions')->name('patients.store');
        Route::get('patients/search', [ReceptionistPhoneBookingController::class, 'search'])->middleware('throttle:patient-search')->name('patients.search');
        Route::get('patients/{patient}/family', [ReceptionistPhoneBookingController::class, 'family'])->whereNumber('patient')->middleware('throttle:patient-search')->name('patients.family');

        Route::post('appointments/{appointment}/vitals', [ClinicalVitalsController::class, 'store'])->whereNumber('appointment')->middleware('throttle:clinical-actions')->name('vitals.store');

        Route::get('holidays', [ReceptionistHolidayController::class, 'index'])->name('holidays.index');
        Route::post('holidays', [ReceptionistHolidayController::class, 'store'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [ReceptionistHolidayController::class, 'destroy'])->whereNumber('holiday')->name('holidays.destroy');
    });
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'admin'])->name('dashboard');

        // ---- Milestone 9: Advanced Admin Management ----
        Route::get('clinics', [AdminClinicController::class, 'index'])->name('clinics.index');
        Route::get('clinics/{clinic}', [AdminClinicController::class, 'show'])->whereNumber('clinic')->name('clinics.show');
        Route::put('clinics/{clinic}', [AdminClinicController::class, 'update'])->whereNumber('clinic')->middleware('throttle:admin-management-actions')->name('clinics.update');

        // Add a verified doctor + clinic/hospital in one form (IDs and first password are generated).
        Route::get('doctors/create', [AdminDoctorOnboardingController::class, 'create'])->name('doctors.create');
        Route::get('doctors/clinics', [AdminDoctorOnboardingController::class, 'clinics'])->middleware('throttle:locations')->name('doctors.clinics');
        Route::post('doctors', [AdminDoctorOnboardingController::class, 'store'])->middleware(['throttle:admin-management-actions', 'throttle:document-uploads'])->name('doctors.store');

        Route::get('doctors', [AdminDoctorVerificationController::class, 'index'])->name('doctors.index');
        Route::get('doctors/{doctor}', [AdminDoctorVerificationController::class, 'show'])->whereNumber('doctor')->name('doctors.show');
        Route::middleware('throttle:admin-management-actions')->group(function () {
            Route::post('doctors/{doctor}/verify', [AdminDoctorVerificationController::class, 'verify'])->whereNumber('doctor')->name('doctors.verify');
            Route::post('doctors/{doctor}/reject', [AdminDoctorVerificationController::class, 'reject'])->whereNumber('doctor')->name('doctors.reject');
        });

        Route::get('applications', [AdminApplicationController::class, 'index'])->name('applications.index');
        Route::get('applications/{application}', [AdminApplicationController::class, 'show'])->whereNumber('application')->name('applications.show');
        Route::middleware('throttle:admin-management-actions')->group(function () {
            Route::post('applications/{application}/start-review', [AdminApplicationController::class, 'startReview'])->whereNumber('application')->name('applications.start-review');
            Route::post('applications/{application}/request-info', [AdminApplicationController::class, 'requestInfo'])->whereNumber('application')->name('applications.request-info');
            Route::post('applications/{application}/approve', [AdminApplicationController::class, 'approve'])->whereNumber('application')->name('applications.approve');
            Route::post('applications/{application}/reject', [AdminApplicationController::class, 'reject'])->whereNumber('application')->name('applications.reject');
            Route::post('applications/{application}/documents', [AdminDocumentController::class, 'upload'])->whereNumber('application')->middleware('throttle:document-uploads')->name('applications.documents.upload');
        });

        Route::get('documents', [AdminDocumentController::class, 'index'])->name('documents.index');
        Route::middleware('throttle:admin-management-actions')->group(function () {
            Route::post('documents/{document}/verify', [AdminDocumentController::class, 'verify'])->whereNumber('document')->name('documents.verify');
            Route::post('documents/{document}/reject', [AdminDocumentController::class, 'reject'])->whereNumber('document')->name('documents.reject');
        });

        Route::get('staff', [AdminStaffController::class, 'index'])->name('staff.index');
        Route::get('staff/{user}/permissions', [AdminStaffController::class, 'permissions'])->whereNumber('user')->name('staff.permissions');
        Route::middleware('throttle:admin-management-actions')->group(function () {
            Route::post('staff/doctors/{doctor}/toggle', [AdminStaffController::class, 'toggleDoctor'])->whereNumber('doctor')->name('staff.doctors.toggle');
            Route::post('staff/receptionists/{receptionist}/toggle', [AdminStaffController::class, 'toggleReceptionist'])->whereNumber('receptionist')->name('staff.receptionists.toggle');
            Route::post('staff/members/{staffMember}/toggle', [AdminStaffController::class, 'toggleStaffMember'])->whereNumber('staffMember')->name('staff.members.toggle');
            Route::post('staff/{user}/permissions', [AdminStaffController::class, 'updatePermission'])->whereNumber('user')->name('staff.permissions.update');
        });

        Route::get('audit-log', [AdminAuditLogController::class, 'index'])->name('audit.index');
        Route::get('analytics', [AdminAnalyticsController::class, 'index'])->name('analytics.index');

        Route::get('alerts', [AdminAlertController::class, 'index'])->name('alerts.index');
        Route::middleware('throttle:admin-management-actions')->group(function () {
            Route::post('alerts/{alert}/read', [AdminAlertController::class, 'markRead'])->whereNumber('alert')->name('alerts.read');
            Route::post('alerts/{alert}/resolve', [AdminAlertController::class, 'resolve'])->whereNumber('alert')->name('alerts.resolve');
            Route::post('alerts/generate', [AdminAlertController::class, 'generate'])->name('alerts.generate');
        });
    });

    // Document view/download is shared by admins (any document) and doctors (their own document only,
    // enforced by DoctorDocumentPolicy) — kept outside the admin-only `role:admin` group for that reason,
    // but still under the `admin.` route-name prefix since it is the same admin-built document screen.
    Route::middleware('role:admin,doctor')->prefix('admin')->name('admin.')->group(function () {
        Route::get('documents/{document}', [AdminDocumentController::class, 'show'])->whereNumber('document')->name('documents.show');
        Route::get('documents/{document}/download', [AdminDocumentController::class, 'download'])->whereNumber('document')->name('documents.download');
    });
});

require __DIR__.'/billing.php';
require __DIR__.'/clinical_enhancements.php';
require __DIR__.'/patient_services.php';

// Doctor-managed clinics: mirrored front-desk routes. MUST be registered before the catch-all below.
require __DIR__.'/doctor_desk.php';

// Unmatched URLs: route through the web group so the 404 page uses the visitor's language (Milestone 11).
Route::match(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '{unmatched}', function (\Illuminate\Http\Request $request) {
    // Keep real 405s: if the same URL exists under another HTTP method, say so instead of pretending it is missing.
    $allow = [];
    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $m) {
        if ($m === $request->method()) {
            continue;
        }
        try {
            $route = Route::getRoutes()->match(\Illuminate\Http\Request::create('/'.ltrim($request->path(), '/'), $m));
            if (empty($route->defaults['catchall'])) {
                $allow[] = $m;
            }
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException) {
            // not routable under this method either
        }
    }
    abort($allow ? 405 : 404, '', $allow ? ['Allow' => implode(', ', $allow)] : []);
})->where('unmatched', '.*')->defaults('catchall', true);

