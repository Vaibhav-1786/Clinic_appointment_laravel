<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes to the existing `audit_logs` table (same semantics as the original add_audit()).
 * Never pass passwords, tokens, OTPs or clinical details in $description.
 */
class AuditLogger
{
    /** Same prefix → module mapping as the original helpers.py */
    private const MODULES = [
        'APPOINTMENT' => 'Appointments', 'WAITLIST' => 'Waitlist',
        'FAMILY_MEMBER' => 'Family', 'INSURANCE' => 'Insurance', 'MEDICINE_CATALOGUE' => 'Medicine Catalogue', 'CARE_CHECKLIST' => 'Care Checklist', 'PATIENT_NOTE_' => 'Patient Notes',
        'PRESCRIPTION' => 'Prescriptions', 'VITALS' => 'Clinical Records', 'DIAGNOSIS' => 'Clinical Records', 'OPD' => 'Queue', 'BULK_NOTIFICATION' => 'Notifications',
        'NOTIFICATION' => 'Notifications', 'NOTE_TEMPLATE' => 'Clinical Notes', 'CONSULTATION_NOTE' => 'Clinical Notes',
        'PATIENT_HISTORY' => 'Clinical Notes', 'DOCTOR_' => 'Doctor Management', 'CLINIC_' => 'Organization Management',
        'RECEPTIONIST_' => 'Receptionist Management', 'APPLICATION' => 'Applications',
        'SWITCH_ORGANIZATION' => 'Organization Management', 'LOGIN' => 'Authentication', 'LOGOUT' => 'Authentication',
        'PASSWORD' => 'Authentication', 'ID_RECOVERY' => 'Authentication', 'LANGUAGE_' => 'Account', 'VIDEO_' => 'Video Consultations', 'INVOICE' => 'Billing', 'PAYMENT' => 'Billing', 'REFUND' => 'Billing', 'BILLING' => 'Billing', 'DOCUMENT_EXPIRY' => 'Document Management',
        'CONSENT_' => 'Consent', 'SECOND_OPINION' => 'Second Opinion', 'SOS_' => 'Assistance Requests', 'VOICE_MESSAGE' => 'Voice Messages', 'INSURANCE_DOC' => 'Insurance Documents',
    ];

    public function log(?int $userId, string $role, string $action, string $description = '', ?int $clinicId = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $userId,
                'role' => $role,
                'action' => $action,
                'module' => $this->module($action),
                'clinic_id' => $clinicId ?? (request()->hasSession() ? request()->session()->get('auth.clinic_id') : null),
                'description' => mb_substr($description, 0, 65000),
                'ip_address' => request()->ip(),
            ]);
        } catch (Throwable $e) {
            // An audit failure must never block the user, but it must be visible to operators.
            Log::error('Audit log write failed', ['action' => $action, 'exception' => $e::class]);
        }
    }

    public function module(string $action): string
    {
        foreach (self::MODULES as $prefix => $label) {
            if (str_starts_with($action, $prefix)) {
                return $label;
            }
        }

        return 'General';
    }
}
