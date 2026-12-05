<?php

namespace App\Services\Admin;

use App\Models\AdminAlert;
use App\Models\Clinic;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Admin alert center (Phase 13). Reuses the existing `admin_alerts` table —
 * no second notification system. Duplicate prevention is enforced here (one
 * unresolved alert per alert_type+entity), inside a transaction with a
 * row lock so two concurrent scheduler runs cannot both insert one.
 */
class AlertService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function raise(string $severity, string $alertType, string $title, ?string $description, ?string $entityType, ?int $entityId, ?string $actionLabel = null, ?string $actionUrl = null): ?AdminAlert
    {
        return DB::transaction(function () use ($severity, $alertType, $title, $description, $entityType, $entityId, $actionLabel, $actionUrl) {
            $existing = AdminAlert::where('alert_type', $alertType)
                ->where('entity_type', $entityType)
                ->where('entity_id', $entityId)
                ->where('is_resolved', false)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return null; // Idempotent: an unresolved alert for this entity already exists.
            }

            return AdminAlert::create([
                'severity' => $severity,
                'alert_type' => $alertType,
                'title' => $title,
                'description' => $description,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action_label' => $actionLabel,
                'action_url' => $actionUrl,
            ]);
        });
    }

    /** Generates the operational alerts this milestone's brief lists. Safe to run repeatedly (e.g. every 15 min). */
    public function generateOperationalAlerts(): int
    {
        $created = 0;

        foreach (DoctorApplication::whereIn('status', [DoctorApplication::STATUS_PENDING, DoctorApplication::STATUS_UNDER_REVIEW])->get() as $app) {
            $a = $this->raise('ATTENTION', 'DOCTOR_APPLICATION_PENDING', "Application #{$app->id} awaiting review", $app->full_name, 'doctor_application', $app->id, 'Review', route('admin.applications.show', $app));
            $created += $a ? 1 : 0;
        }

        foreach (Clinic::where('approval_status', 'PENDING')->get() as $clinic) {
            $a = $this->raise('ATTENTION', 'CLINIC_APPLICATION_PENDING', "Clinic \"{$clinic->name}\" awaiting approval", $clinic->address, 'clinic', $clinic->id, 'Review', route('admin.clinics.show', $clinic));
            $created += $a ? 1 : 0;
        }

        foreach (DoctorDocument::where('status', DoctorDocument::STATUS_PENDING)->get() as $doc) {
            $a = $this->raise('ATTENTION', 'DOCUMENT_PENDING_VERIFICATION', "Document #{$doc->id} ({$doc->doc_type}) awaiting verification", $doc->original_name, 'doctor_document', $doc->id, 'Verify', route('admin.documents.show', $doc));
            $created += $a ? 1 : 0;
        }

        $created += $this->generateExpiryAlerts();

        return $created;
    }

    private function generateExpiryAlerts(): int
    {
        $created = 0;
        $today = now()->toDateString();

        foreach ([30 => 'expiry_alerted_30', 15 => 'expiry_alerted_15', 7 => 'expiry_alerted_7', 0 => 'expiry_alerted_0'] as $days => $column) {
            $threshold = now()->copy()->addDays($days)->toDateString();
            $docs = DoctorDocument::whereNotNull('expiry_date')
                ->where('expiry_date', '<=', $threshold)
                ->where('status', '!=', DoctorDocument::STATUS_REJECTED)
                ->where($column, false)
                ->get();

            foreach ($docs as $doc) {
                $expired = $doc->expiry_date->toDateString() < $today;
                $severity = $expired ? 'URGENT' : ($days <= 7 ? 'ATTENTION' : 'INFORMATION');
                $label = $expired ? 'expired' : "expires in <= {$days} days";
                $alertType = $expired ? 'DOCUMENT_EXPIRED' : 'DOCUMENT_EXPIRING';

                $a = $this->raise($severity, $alertType, "Document #{$doc->id} ({$doc->doc_type}) {$label}", $doc->original_name, 'doctor_document', $doc->id, 'Review', route('admin.documents.show', $doc));
                $created += $a ? 1 : 0;

                $doc->update([$column => true] + ($expired ? ['status' => DoctorDocument::STATUS_EXPIRED] : []));
            }
        }

        return $created;
    }

    public function markRead(AdminAlert $alert): void
    {
        $alert->update(['is_read' => true]);
    }

    public function resolve(AdminAlert $alert, User $admin): void
    {
        $alert->update(['is_resolved' => true, 'is_read' => true, 'resolved_by_admin_id' => $admin->id, 'resolved_at' => now()]);
        $this->audit->log($admin->id, 'admin', 'ALERT_RESOLVED', "alert=#{$alert->id} ({$alert->alert_type})");
    }
}
