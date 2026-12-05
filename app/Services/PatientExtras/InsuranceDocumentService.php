<?php

namespace App\Services\PatientExtras;

use App\Models\Document;
use App\Models\InsuranceProfile;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Insurance documents extend the EXISTING insurance_profiles records and the existing versioned `documents` table.
 * Files are private (`local` disk). "Status" here is document validity only: this is NOT insurer verification and never approves a claim.
 */
class InsuranceDocumentService
{
    public const TYPES = ['insurance:policy_card' => 'Policy card', 'insurance:policy_document' => 'Policy document', 'insurance:claim_form' => 'Claim form', 'insurance:id_proof' => 'ID proof', 'insurance:other' => 'Other'];
    public const MIME = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private readonly AuditLogger $audit, private readonly PatientExtrasNotifier $notify) {}

    public function upload(User $actor, InsuranceProfile $profile, UploadedFile $file, string $type, ?string $expiresOn, ?Document $replaces = null): Document
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_PATIENT && (int) $actor->patient?->id === (int) $profile->patient_id, 403);
        if (! isset(self::TYPES[$type])) {
            throw ValidationException::withMessages(['doc_type' => 'Choose a valid document type.']);
        }
        if ($expiresOn !== null && $expiresOn !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresOn)) {
            throw ValidationException::withMessages(['expires_on' => 'Enter a valid expiry date.']);
        }
        $max = (int) config('clinicconnect.patient_extras.insurance_doc_max_bytes');
        if (! $file->isValid() || $file->getSize() === 0 || $file->getSize() > $max) {
            throw ValidationException::withMessages(['file' => 'The file is empty or larger than '.intdiv($max, 1048576).' MB.']);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());   // sniffed from the BYTES
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! isset(self::MIME[$mime]) || ! in_array($ext, [self::MIME[$mime], $mime === 'image/jpeg' ? 'jpeg' : self::MIME[$mime]], true)) {
            throw ValidationException::withMessages(['file' => 'Only PDF, JPG or PNG files are accepted, and the extension must match the content.']);
        }
        $path = 'insurance/'.$profile->patient_id.'/'.Str::uuid()->toString().'.'.self::MIME[$mime];
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        return DB::transaction(function () use ($actor, $profile, $file, $type, $expiresOn, $replaces, $path, $mime) {
            $version = 1;
            $parent = null;
            if ($replaces) {
                $old = Document::query()->whereKey($replaces->id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $old->patient_id === (int) $profile->patient_id && (int) $old->insurance_profile_id === (int) $profile->id, 403);
                if (! $old->is_latest) {
                    throw ValidationException::withMessages(['file' => 'This document was already replaced.']);
                }
                $parent = $old->parent_document_id ?? $old->id;
                $version = $old->version_number + 1;
                $old->update(['is_latest' => false, 'status' => 'archived']);
            }
            $doc = Document::query()->create([
                'patient_id' => $profile->patient_id, 'parent_document_id' => $parent, 'version_number' => $version, 'is_latest' => true, 'status' => 'active', 'uploaded_by' => $actor->id,
                'doc_type' => $type, 'file_path' => $path, 'original_name' => Str::limit(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()), 120, ''),
                'insurance_profile_id' => $profile->id, 'expires_on' => $expiresOn ?: null, 'mime_type' => $mime, 'size_bytes' => $file->getSize(),
            ]);
            $this->audit->log($actor->id, $actor->role, $replaces ? 'INSURANCE_DOC_REPLACED' : 'INSURANCE_DOC_UPLOADED', "document=#{$doc->id} profile=#{$profile->id} v{$version}");

            return $doc;
        });
    }

    /** Patient owner, or a receptionist at a clinic that has seen the patient (same rule as the masked policy view). Doctors/admins: no. */
    public function canView(User $u, Document $d): bool
    {
        if (! $u->is_active || $d->insurance_profile_id === null) {
            return false;
        }
        $patient = Patient::query()->find($d->patient_id);

        return $patient !== null && ($u->role === User::ROLE_PATIENT ? (int) $u->patient?->id === (int) $d->patient_id
            : (($u->role === User::ROLE_RECEPTIONIST || app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor($u)) && $u->can('view', $patient)));
    }

    public function download(User $u, Document $d)
    {
        abort_unless($this->canView($u, $d) && Storage::disk('local')->exists($d->file_path), 404);
        $this->audit->log($u->id, $u->role, 'INSURANCE_DOC_DOWNLOADED', "document=#{$d->id}");

        return Storage::disk('local')->download($d->file_path, $d->original_name ?: 'insurance-document', ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** Validity of the FILE only: archived | expired | expiring_soon | no_expiry | valid. */
    public static function status(Document $d): string
    {
        if (! $d->is_latest || $d->status === 'archived') {
            return 'archived';
        }
        if ($d->expires_on === null) {
            return 'no_expiry';
        }
        $today = CarbonImmutable::today();
        if ($d->expires_on->lt($today)) {
            return 'expired';
        }

        return $d->expires_on->lte($today->addDays((int) config('clinicconnect.patient_extras.insurance_doc_expiry_warn_days'))) ? 'expiring_soon' : 'valid';
    }

    /** Daily job: one notification per document per state (expiring_soon / expired). @return int */
    public function notifyExpiries(): int
    {
        $n = 0;
        $limit = CarbonImmutable::today()->addDays((int) config('clinicconnect.patient_extras.insurance_doc_expiry_warn_days'))->toDateString();
        Document::query()->whereNotNull('insurance_profile_id')->where('is_latest', 1)->whereNotNull('expires_on')->whereDate('expires_on', '<=', $limit)->orderBy('id')->each(function (Document $d) use (&$n) {
            $state = self::status($d);
            $uid = Patient::query()->find($d->patient_id)?->user_id;
            if (! $uid || ! in_array($state, ['expiring_soon', 'expired'], true)) {
                return;
            }
            // Subject ids are integers: document id * 10 + state => one delivery per (document, state).
            $r = $this->notify->to((int) $uid, null, 'system', 'insurance_doc_'.$state, $state === 'expired' ? 'An insurance document has expired' : 'An insurance document expires soon',
                ['Document: '.($d->original_name ?: '#'.$d->id), 'Expiry date: '.$d->expires_on->toDateString()], 'normal', ['document', $d->id], ['insurance_doc', $d->id * 10 + ($state === 'expired' ? 2 : 1)]);
            $n += in_array($r['in_app'], ['SENT', 'QUEUED', 'PENDING'], true) ? 1 : 0;
        });

        return $n;
    }
}
