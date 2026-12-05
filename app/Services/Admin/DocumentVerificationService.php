<?php

namespace App\Services\Admin;

use App\Models\AdminAlert;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Secure, private document storage for clinic/doctor onboarding (Phase 5) and
 * its verification + expiry lifecycle (Phase 6).
 *
 * Security measures (all enforced here, not just at the HTTP-form layer):
 *  - stored on the `local` disk (storage/app/private, never `serve`d publicly)
 *  - randomized stored filename — the original filename is kept only as a label
 *  - extension allow-list + MIME sniffed from file content (not the client header)
 *  - size limit
 *  - every download goes through an authorization check (see DoctorDocumentPolicy)
 */
class DocumentVerificationService
{
    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];
    private const ALLOWED_MIME = ['application/pdf', 'image/jpeg', 'image/png'];
    private const MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    public function __construct(private readonly AuditLogger $audit) {}

    public function upload(DoctorApplication $application, UploadedFile $file, string $docType, User $admin, ?string $issueDate = null, ?string $expiryDate = null, ?DoctorDocument $replaces = null): DoctorDocument
    {
        $this->validateFile($file);

        // Randomized, non-guessable stored name. The extension comes from the client-supplied
        // filename, but validateFile() above already rejected anything not in ALLOWED_EXTENSIONS,
        // so only a safe, allow-listed extension (pdf/jpg/jpeg/png) ever reaches this line - this
        // is what prevents executable uploads (e.g. "x.php.pdf") and path traversal, not the
        // source of the string itself. getClientOriginalExtension() returns only the trailing
        // extension token (never a path), so it carries no traversal risk on its own either way.
        $extension = strtolower($file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString().'.'.$extension;

        // Captured by reference as soon as a real file is known to exist on disk. The outer
        // catch below fires for two distinct failure modes that both leave this upload
        // uncommitted, and both must result in the same cleanup: (a) something inside the
        // closure throws (doc creation, the $replaces update, or the audit log write), or
        // (b) the closure returns successfully but DB::transaction()'s own commit() call
        // subsequently fails - which happens *after* the closure (and its own try/catch, in an
        // earlier version of this method) has already returned, so only a variable visible to
        // the outer scope can carry that information forward. Using one shared catch for both
        // cases, keyed off this one variable, is what makes case (b) actually get cleaned up.
        $writtenPath = null;

        try {
            return DB::transaction(function () use ($application, $file, $docType, $admin, $issueDate, $expiryDate, $replaces, $storedName, &$writtenPath) {
                // storeAs() returns a path string on success. On failure it is false - not an
                // exception - because the 'local' disk is configured with 'throw' => false
                // (config/filesystems.php). A truthiness check is not enough (a falsy but
                // non-empty string would pass it), so both "not a string" and "empty string" are
                // checked explicitly. Nothing has been written to disk in that case, so nothing
                // needs cleanup - but a row must never be created with an invalid file_path.
                $path = $file->storeAs('doctor-documents/'.$application->id, $storedName, 'local');

                if (! is_string($path) || $path === '') {
                    throw new \RuntimeException('Failed to store the uploaded document file.');
                }

                // Only now, once we know a real file exists on disk, is $writtenPath set - this
                // is what the outer catch uses to know whether there is anything to clean up,
                // and it is always the path of *this* call's own new file, never $replaces's.
                $writtenPath = $path;

                $doc = DoctorDocument::create([
                    'doctor_id' => $application->resulting_doctor_id,
                    'application_id' => $application->id,
                    'doc_type' => $docType,
                    'file_path' => $path,
                    'stored_name' => $storedName,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'uploaded_at' => now(),
                    'issue_date' => $issueDate,
                    'expiry_date' => $expiryDate,
                    'replaces_document_id' => $replaces?->id,
                ]);

                if ($replaces) {
                    // History is preserved — the old row is kept, not deleted; it is just no
                    // longer the active copy for that doc_type. This update only ever touches
                    // the existing $replaces row, never the file or row just written above, so a
                    // failure here cannot affect the replaced document's own file — only the
                    // newly uploaded one (via $writtenPath) is ever a candidate for cleanup.
                    $replaces->update(['status' => DoctorDocument::STATUS_REJECTED, 'rejection_reason' => 'Superseded by document #'.$doc->id]);
                }

                $this->audit->log($admin->id, $admin->role, 'DOCUMENT_UPLOADED', "doc_type={$docType} application=#{$application->id} document=#{$doc->id}");

                return $doc;
            });
        } catch (\Throwable $e) {
            // Reached for both failure modes described above - the row was never actually
            // committed either way. If $writtenPath is still null, the failure happened at or
            // before storeAs() itself and there is nothing on disk to clean up. If it was
            // successfully committed (the try above returns normally), this catch never runs and
            // the file is never touched - only an uncommitted transaction reaches here.
            if ($writtenPath !== null) {
                $cleanupFailureReason = null;

                try {
                    $deleted = Storage::disk('local')->delete($writtenPath);
                    if (! $deleted) {
                        // Returns false on failure rather than throwing (see above) - that must
                        // be treated as a real cleanup failure, not silently ignored.
                        $cleanupFailureReason = 'Storage::delete() returned false.';
                    }
                } catch (\Throwable $cleanupError) {
                    $cleanupFailureReason = $cleanupError->getMessage();
                }

                if ($cleanupFailureReason !== null) {
                    // By this point DB::transaction() has already rolled back (or the commit
                    // never happened), so this audit-log write is a fresh, independent statement
                    // - not part of the failed transaction - and will actually persist. This is
                    // why it happens out here rather than inside the closure's own scope.
                    // Best-effort only: AuditLogger::log() already never throws on its own, but
                    // the try/catch here is a second line of defense so a logging problem can
                    // never replace or mask the original exception.
                    try {
                        $this->audit->log($admin->id, $admin->role, 'DOCUMENT_UPLOAD_CLEANUP_FAILED', "path={$writtenPath} cause={$e->getMessage()} cleanup_error={$cleanupFailureReason}");
                    } catch (\Throwable) {
                        // Audit logging itself failing must not mask the original exception either.
                    }
                }
            }

            throw $e;
        }
    }

    private function validateFile(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'The upload failed or was incomplete.']);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'File exceeds the 10 MB limit.']);
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file' => 'Allowed file types: '.implode(', ', self::ALLOWED_EXTENSIONS).'.']);
        }
        // getMimeType() sniffs the actual file content (fileinfo), not the
        // client-supplied Content-Type header, so a renamed executable is caught.
        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw ValidationException::withMessages(['file' => 'The file content does not match an allowed document type.']);
        }
    }

    public function verify(DoctorDocument $doc, User $admin): DoctorDocument
    {
        $doc->update([
            'status' => DoctorDocument::STATUS_VERIFIED,
            'verified_by_admin_id' => $admin->id,
            'verified_at' => now(),
            'rejection_reason' => null,
        ]);
        $this->audit->log($admin->id, 'admin', 'DOCUMENT_VERIFIED', "document=#{$doc->id}");
        $this->resolveRelatedAlert($doc, 'DOCUMENT_PENDING_VERIFICATION');

        return $doc->fresh();
    }

    public function reject(DoctorDocument $doc, User $admin, string $reason): DoctorDocument
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A rejection reason is required.']);
        }
        $doc->update([
            'status' => DoctorDocument::STATUS_REJECTED,
            'verified_by_admin_id' => $admin->id,
            'verified_at' => now(),
            'rejection_reason' => $reason,
        ]);
        $this->audit->log($admin->id, 'admin', 'DOCUMENT_REJECTED', "document=#{$doc->id}: {$reason}");
        $this->resolveRelatedAlert($doc, 'DOCUMENT_PENDING_VERIFICATION');

        return $doc->fresh();
    }

    /** Streams the file through a secure, authorized download — never a public URL. */
    public function downloadResponse(DoctorDocument $doc)
    {
        abort_unless(Storage::disk('local')->exists($doc->file_path), 404);

        return Storage::disk('local')->download($doc->file_path, $doc->original_name ?: $doc->stored_name);
    }

    private function resolveRelatedAlert(DoctorDocument $doc, string $alertType): void
    {
        AdminAlert::where('alert_type', $alertType)
            ->where('entity_type', 'doctor_document')
            ->where('entity_id', $doc->id)
            ->where('is_resolved', false)
            ->update(['is_resolved' => true, 'resolved_at' => now()]);
    }
}
