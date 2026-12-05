<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Billing\InvoiceService;
use App\Services\Clinics\FrontDesk;

/**
 * Billing access (every route and every action goes through here; the clinic always comes from the SERVER-SIDE session, never from input).
 *  patient       own invoices only (patient_id). Family-member visits are billed to the account holder, same as appointments.
 *  doctor        READ-ONLY, only invoices of their own appointments at the clinic they logged in to. No create/edit/approve/delete/payment.
 *  receptionist  invoices of the logged-in clinic, limited to the doctors in their access scope (ReceptionistScope).
 *  admin         read-only review of all invoices + the approval queue. Admin does not record payments or edit lines.
 */
class InvoicePolicy
{
    public function __construct(private readonly ReceptionistScope $scope, private readonly FrontDesk $desk) {}

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            User::ROLE_ADMIN => true,
            User::ROLE_PATIENT => $user->patient && (int) $invoice->patient_id === (int) $user->patient->id && $invoice->status !== Invoice::DRAFT,   // patients never see drafts
            User::ROLE_DOCTOR => $user->doctor && $this->sessionClinic() === (int) $invoice->clinic_id
                && (int) Appointment::query()->whereKey($invoice->appointment_id)->value('doctor_id') === (int) $user->doctor->id,
            User::ROLE_RECEPTIONIST => $this->receptionistManages($user, $invoice->clinic_id, (int) Appointment::query()->whereKey($invoice->appointment_id)->value('doctor_id')),
            default => false,
        };
    }

    /** Create/edit lines, discount, issue, attach insurance, record payment, request void/refund: receptionists in scope only. */
    public function manage(User $user, Invoice $invoice): bool
    {
        return $user->is_active && $this->isBillingStaff($user) && $this->view($user, $invoice);
    }

    /** @param Appointment $appointment the visit being billed */
    public function createFor(User $user, Appointment $appointment): bool
    {
        return $user->is_active && $this->isBillingStaff($user) && $this->receptionistManages($user, $appointment->clinic_id, (int) $appointment->doctor_id);
    }

    public function viewReceipt(User $user, Payment $payment): bool
    {
        $invoice = Invoice::query()->find($payment->invoice_id);

        return $invoice !== null && $this->view($user, $invoice);
    }

    /** Approvals, review clearing, billing configuration. */
    public function administer(User $user): bool
    {
        return $user->is_active && $user->role === User::ROLE_ADMIN;
    }

    /** Doctors and admins see money but not the patient's insurance policy details. */
    public function viewInsurance(User $user, Invoice $invoice): bool
    {
        return (in_array($user->role, [User::ROLE_PATIENT, User::ROLE_RECEPTIONIST], true) || $this->desk->isDeskDoctor($user)) && $this->view($user, $invoice);
    }

    private function receptionistManages(User $user, int $clinicId, int $doctorId): bool
    {
        $rec = $this->desk->actor($user);

        return $rec instanceof Receptionist && $this->sessionClinic() === (int) $clinicId && $this->scope->canManageDoctor($rec, (int) $clinicId, $doctorId);
    }

    /** Receptionists, and doctors who run the front desk of a doctor-managed clinic (they then also hold the receptionist billing duties). */
    private function isBillingStaff(User $user): bool
    {
        return $user->role === User::ROLE_RECEPTIONIST || $this->desk->isDeskDoctor($user);
    }

    private function sessionClinic(): ?int
    {
        $c = request()->hasSession() ? request()->session()->get('auth.clinic_id') : null;

        return $c !== null ? (int) $c : null;
    }
}
