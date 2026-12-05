<?php

use App\Http\Controllers\Admin\BillingController as AdminBilling;
use App\Http\Controllers\Billing\InvoiceViewController;
use App\Http\Controllers\Doctor\BillingController as DoctorBilling;
use App\Http\Controllers\Patient\BillingController as PatientBilling;
use App\Http\Controllers\Patient\InsuranceController;
use App\Http\Controllers\Receptionist\BillingController as RecBilling;
use App\Http\Controllers\Receptionist\PatientInsuranceController;
use Illuminate\Support\Facades\Route;

/* Milestone 7 - billing. Included from web.php. Authorization = role middleware + policies; writes are rate-limited. */
Route::middleware(['auth', 'auth.session', 'account.active'])->group(function () {
    // Shared read-only screens (InvoicePolicy decides who may open which invoice / receipt).
    Route::get('/invoices/{invoice}', [InvoiceViewController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceViewController::class, 'print'])->name('invoices.print');
    Route::get('/payments/{payment}/receipt', [InvoiceViewController::class, 'receipt'])->name('payments.receipt');

    Route::middleware('role:receptionist')->prefix('receptionist/billing')->name('receptionist.billing.')->group(function () {
        Route::get('/', [RecBilling::class, 'dashboard'])->name('dashboard');
        Route::get('/invoices', [RecBilling::class, 'index'])->name('invoices.index');
        Route::get('/invoices/create', [RecBilling::class, 'create'])->name('invoices.create');
        Route::get('/payments', [RecBilling::class, 'payments'])->name('payments.index');
        Route::middleware('throttle:billing-actions')->group(function () {
            Route::post('/invoices', [RecBilling::class, 'store'])->name('invoices.store');
            Route::post('/invoices/{invoice}/consultation-fee', [RecBilling::class, 'addFee'])->name('invoices.fee');
            Route::post('/invoices/{invoice}/items', [RecBilling::class, 'storeItem'])->name('items.store');
            Route::put('/invoices/{invoice}/items/{item}', [RecBilling::class, 'updateItem'])->name('items.update');
            Route::delete('/invoices/{invoice}/items/{item}', [RecBilling::class, 'destroyItem'])->name('items.destroy');
            Route::put('/invoices/{invoice}/discount', [RecBilling::class, 'discount'])->name('discount');
            Route::put('/invoices/{invoice}/supply', [RecBilling::class, 'supply'])->name('supply');
            Route::post('/invoices/{invoice}/issue', [RecBilling::class, 'issue'])->name('issue');
            Route::post('/invoices/{invoice}/void', [RecBilling::class, 'void'])->name('void');
            Route::put('/invoices/{invoice}/insurance', [RecBilling::class, 'insurance'])->name('insurance');
            Route::post('/invoices/{invoice}/payments', [RecBilling::class, 'recordPayment'])->name('payments.store');
            Route::post('/payments/{payment}/refund', [RecBilling::class, 'refund'])->name('refund');
        });
    });
    Route::get('/receptionist/patients/{patient}/insurance', [PatientInsuranceController::class, 'show'])->middleware('role:receptionist')->name('receptionist.patients.insurance');

    Route::middleware('role:doctor')->get('/doctor/billing', [DoctorBilling::class, 'index'])->name('doctor.billing.index');

    Route::middleware('role:patient')->prefix('patient')->name('patient.')->group(function () {
        Route::get('/billing/invoices', [PatientBilling::class, 'invoices'])->name('billing.invoices');
        Route::get('/billing/payments', [PatientBilling::class, 'payments'])->name('billing.payments');
        Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index');
        Route::get('/insurance/create', [InsuranceController::class, 'create'])->name('insurance.create');
        Route::get('/insurance/{profile}/edit', [InsuranceController::class, 'edit'])->name('insurance.edit');
        Route::middleware('throttle:billing-actions')->group(function () {
            Route::post('/insurance', [InsuranceController::class, 'store'])->name('insurance.store');
            Route::put('/insurance/{profile}', [InsuranceController::class, 'update'])->name('insurance.update');
            Route::post('/insurance/{profile}/primary', [InsuranceController::class, 'primary'])->name('insurance.primary');
            Route::delete('/insurance/{profile}', [InsuranceController::class, 'destroy'])->name('insurance.destroy');
        });
    });

    Route::middleware('role:admin')->prefix('admin/billing')->name('admin.billing.')->group(function () {
        Route::get('/', [AdminBilling::class, 'overview'])->name('overview');
        Route::get('/invoices', [AdminBilling::class, 'invoices'])->name('invoices');
        Route::get('/approvals', [AdminBilling::class, 'approvals'])->name('approvals');
        Route::get('/events', [AdminBilling::class, 'events'])->name('events');
        Route::middleware('throttle:billing-actions')->group(function () {
            Route::post('/approvals/{approval}/decide', [AdminBilling::class, 'decide'])->name('decide');
            Route::post('/invoices/{invoice}/review', [AdminBilling::class, 'clearReview'])->name('review');
        });
    });
});
