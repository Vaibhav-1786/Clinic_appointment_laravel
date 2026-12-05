<?php

namespace Tests\Feature\AdminManagement;

use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DocumentSecurityTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function application(): DoctorApplication
    {
        return DoctorApplication::create(['full_name' => 'Dr Upload Test', 'clinic_name' => 'Upload Test Clinic']);
    }

    public function test_admin_can_upload_a_valid_pdf_document(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');

        $this->actingAs($admin)
            ->post(route('admin.applications.documents.upload', $app), ['file' => $file, 'doc_type' => 'degree_certificate'])
            ->assertRedirect();

        $this->assertDatabaseHas('doctor_documents', ['application_id' => $app->id, 'doc_type' => 'degree_certificate', 'status' => 'PENDING']);
        $doc = DoctorDocument::first();
        // Stored under a randomized name, not the original filename -> no path traversal / overwrite via filename.
        $this->assertNotSame('cert.pdf', $doc->stored_name);
        $this->assertSame('cert.pdf', $doc->original_name);
        $this->assertStringContainsString($app->id.'/', $doc->file_path);
        Storage::disk('local')->assertExists($doc->file_path);
    }

    public function test_a_storage_write_failure_never_creates_a_database_record(): void
    {
        // Regression test for a real storage write failure, induced here (not mocked) by
        // pre-creating a plain file at the exact path the service needs to use as a directory
        // ("doctor-documents/{application id}"), so Flysystem's local adapter cannot create that
        // directory to write the new file into it.
        //
        // Empirically (verified by probing this exact scenario directly before writing this
        // test), this specific failure mode throws League\Flysystem\UnableToCreateDirectory
        // rather than returning false - despite the 'local' disk being configured with
        // 'throw' => false in config/filesystems.php. That config applies to the write/delete
        // operations Laravel's FilesystemAdapter wraps; a directory-creation failure raised
        // before the write is attempted is not one of them. A permission-based failure (chmod 0)
        // was also tried and could not be used to reproduce a false-returning failure either,
        // because this suite (like the rest of this sandbox) runs as root, which bypasses Unix
        // permission checks entirely - so no real trigger for the "storeAs() returns false"
        // sub-case could be constructed in this environment. The explicit
        // `! is_string($path) || $path === ''` check in DocumentVerificationService::upload()
        // is kept regardless: Laravel's own documented return type for storeAs() is
        // `string|false`, and defending against the documented contract is correct even where
        // this sandbox can't reproduce every way to trigger it.
        //
        // What *is* exercised for real here is the other half of the same requirement: whatever
        // the failure's shape, it must be impossible to reach DoctorDocument::create() with an
        // invalid path, and no row may be created at all.
        $admin = Fixtures::user('admin');
        $app = $this->application();
        Storage::disk('local')->put('doctor-documents/'.$app->id, 'blocking file, not a directory');

        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');
        $service = app(\App\Services\Admin\DocumentVerificationService::class);

        try {
            $service->upload($app, $file, 'degree_certificate', $admin);
            $this->fail('Expected the storage write failure to propagate as an exception.');
        } catch (\Throwable $e) {
            $this->assertStringContainsStringIgnoringCase('directory', $e->getMessage());
        }

        $this->assertDatabaseCount('doctor_documents', 0);

        // Sanity: the pre-existing blocking file itself must be untouched.
        $this->assertSame('blocking file, not a directory', Storage::disk('local')->get('doctor-documents/'.$app->id));
    }

    public function test_storeas_returning_false_is_detected_and_never_reaches_the_database(): void
    {
        // Closes the gap test_a_storage_write_failure_never_creates_a_database_record documents:
        // no real filesystem trigger in this (root-running) sandbox could make storeAs() return
        // false rather than throw, so this test mocks only the Storage facade's disk() call to
        // directly exercise that specific branch of DocumentVerificationService::upload(). This
        // is unrelated to Eloquent's event dispatcher - no model event listener is touched - and
        // the real UploadedFile/Flysystem code is simply not invoked for this one call.
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');

        $fakeDisk = Storage::disk('local');
        $mockDisk = \Mockery::mock($fakeDisk);
        $mockDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($mockDisk);

        $service = app(\App\Services\Admin\DocumentVerificationService::class);

        try {
            $service->upload($app, $file, 'degree_certificate', $admin);
            $this->fail('Expected the false return from storeAs() to be detected and thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Failed to store the uploaded document file.', $e->getMessage());
        }

        $this->assertDatabaseCount('doctor_documents', 0);
    }

    public function test_successful_upload_stores_both_the_file_and_the_database_record(): void
    {
        // Same scenario as test_admin_can_upload_a_valid_pdf_document, but through the service
        // directly (rather than the HTTP route) to pin down exactly what the orphan-cleanup
        // change in DocumentVerificationService::upload() must continue to do on the happy path.
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');

        $service = app(\App\Services\Admin\DocumentVerificationService::class);
        $doc = $service->upload($app, $file, 'degree_certificate', $admin);

        $this->assertDatabaseHas('doctor_documents', [
            'id' => $doc->id,
            'application_id' => $app->id,
            'doc_type' => 'degree_certificate',
            'status' => 'PENDING',
        ]);
        Storage::disk('local')->assertExists($doc->file_path);
    }

    /**
     * Note on how the DB failure is induced in the next two tests: an earlier version of this
     * suite used DoctorDocument::creating() + DoctorDocument::flushEventListeners() to simulate a
     * DB failure. flushEventListeners() clears *every* listener registered on the model, not just
     * the one added here - today that happens to be harmless because DoctorDocument has no other
     * listener of its own, but it's a process-wide side effect that would silently break any
     * future creating/saving/deleting hook added to this model for the rest of the test run.
     * Instead, these tests induce a *real* database failure: 'doc_type' is a MySQL ENUM column
     * (see 033_create_doctor_documents_table.php) with a fixed set of allowed values, and
     * DocumentVerificationService::upload() does not itself re-validate $docType (that happens at
     * the HTTP/FormRequest layer, which these tests deliberately bypass by calling the service
     * directly). Passing a value outside the enum causes MySQL (strict mode, the project's
     * default) to reject the INSERT with a genuine QueryException - no event-dispatcher mutation,
     * global or otherwise, is needed.
     */
    private const INVALID_DOC_TYPE = 'not_a_real_enum_value_for_test';

    public function test_a_database_failure_after_file_storage_removes_the_newly_uploaded_file(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');

        $service = app(\App\Services\Admin\DocumentVerificationService::class);

        try {
            $service->upload($app, $file, self::INVALID_DOC_TYPE, $admin);
            $this->fail('Expected the invalid enum value to cause a real database failure.');
        } catch (\Throwable $e) {
            // Whatever the underlying driver exception is (QueryException wrapping a MySQL enum
            // truncation/constraint error), it must reach the caller unchanged, not be replaced
            // by a cleanup-related error.
            $this->assertStringNotContainsString('cleanup', strtolower($e->getMessage()));
        }

        $this->assertDatabaseCount('doctor_documents', 0);
        $remaining = Storage::disk('local')->allFiles('doctor-documents/'.$app->id);
        $this->assertSame([], $remaining, 'the file written before the failed insert should have been deleted, not left orphaned');
    }

    public function test_an_existing_replacement_document_is_untouched_if_the_new_upload_fails(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();

        // A real, successful prior upload that the next call will attempt to replace.
        $service = app(\App\Services\Admin\DocumentVerificationService::class);
        $original = $service->upload($app, UploadedFile::fake()->create('old.pdf', 200, 'application/pdf'), 'degree_certificate', $admin);
        $this->assertSame('PENDING', $original->fresh()->status);
        Storage::disk('local')->assertExists($original->file_path);

        // Now the replacement upload's own insert fails (invalid enum value), after its own new
        // file was already written.
        try {
            $service->upload($app, UploadedFile::fake()->create('new.pdf', 200, 'application/pdf'), self::INVALID_DOC_TYPE, $admin, null, null, $original);
            $this->fail('Expected the invalid enum value to cause a real database failure.');
        } catch (\Throwable) {
            // expected
        }

        $original->refresh();
        // The transaction rolled back, so the replaced document must still be PENDING, not
        // REJECTED - and its own file (a different path from the failed new upload) must still
        // exist: cleanup only ever targets the new upload's own file.
        $this->assertSame('PENDING', $original->status);
        Storage::disk('local')->assertExists($original->file_path);
        $this->assertDatabaseCount('doctor_documents', 1);
    }

    public function test_a_successful_cleanup_after_a_database_failure_writes_no_cleanup_failure_log(): void
    {
        // On the ordinary failure path (the fake disk deletes the orphaned file successfully),
        // no DOCUMENT_UPLOAD_CLEANUP_FAILED entry should ever appear - that action is reserved
        // for when cleanup itself goes wrong. This also pins down, as a regression guard, that
        // the cleanup-failure branch added during review doesn't fire on every failed upload.
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('cert.pdf', 500, 'application/pdf');

        $service = app(\App\Services\Admin\DocumentVerificationService::class);

        try {
            $service->upload($app, $file, self::INVALID_DOC_TYPE, $admin);
            $this->fail('Expected the invalid enum value to cause a real database failure.');
        } catch (\Throwable) {
            // expected - the underlying QueryException/driver exception, asserted in the
            // dedicated test above.
        }

        $this->assertDatabaseMissing('audit_logs', ['action' => 'DOCUMENT_UPLOAD_CLEANUP_FAILED']);
    }

    public function test_disallowed_file_extension_is_rejected(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload');

        $this->actingAs($admin)
            ->post(route('admin.applications.documents.upload', $app), ['file' => $file, 'doc_type' => 'degree_certificate'])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('doctor_documents', 0);
    }

    public function test_a_file_whose_actual_mime_type_does_not_match_an_allowed_document_type_is_rejected(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        // A .pdf-named file whose reported/sniffed MIME is something else entirely (e.g. a renamed
        // script): the service checks getMimeType() — the actual content type — not the extension alone.
        $file = UploadedFile::fake()->create('cert.pdf', 10)->mimeType('application/x-php');

        $this->actingAs($admin)
            ->post(route('admin.applications.documents.upload', $app), ['file' => $file, 'doc_type' => 'degree_certificate'])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('doctor_documents', 0);
    }

    public function test_oversized_file_is_rejected(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $file = UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf'); // 11 MB > 10 MB limit

        $this->actingAs($admin)
            ->post(route('admin.applications.documents.upload', $app), ['file' => $file, 'doc_type' => 'degree_certificate'])
            ->assertSessionHasErrors('file');
    }

    public function test_doctor_cannot_view_or_download_another_doctors_document(): void
    {
        $clinic = Fixtures::clinic();
        $doctorA = Fixtures::doctor($clinic);
        $doctorB = Fixtures::doctor($clinic);
        $app = DoctorApplication::create(['full_name' => 'X', 'resulting_doctor_id' => $doctorA->id]);
        $doc = DoctorDocument::create(['application_id' => $app->id, 'doctor_id' => $doctorA->id, 'doc_type' => 'identity_proof', 'file_path' => 'doctor-documents/1/f.pdf', 'original_name' => 'f.pdf']);

        $this->asDoctor($doctorB, $clinic)->get(route('admin.documents.show', $doc))->assertStatus(403);
        $this->asDoctor($doctorB, $clinic)->get(route('admin.documents.download', $doc))->assertStatus(403);
    }

    public function test_doctor_can_view_their_own_document(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $app = DoctorApplication::create(['full_name' => 'X', 'resulting_doctor_id' => $doctor->id]);
        $doc = DoctorDocument::create(['application_id' => $app->id, 'doctor_id' => $doctor->id, 'doc_type' => 'identity_proof', 'file_path' => 'doctor-documents/1/f.pdf', 'original_name' => 'f.pdf']);

        $this->asDoctor($doctor, $clinic)->get(route('admin.documents.show', $doc))->assertOk();
    }

    public function test_only_admin_can_verify_a_document_not_the_owning_doctor(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $app = DoctorApplication::create(['full_name' => 'X', 'resulting_doctor_id' => $doctor->id]);
        $doc = DoctorDocument::create(['application_id' => $app->id, 'doctor_id' => $doctor->id, 'doc_type' => 'identity_proof', 'file_path' => 'doctor-documents/1/f.pdf', 'original_name' => 'f.pdf']);

        $this->asDoctor($doctor, $clinic)->post(route('admin.documents.verify', $doc))->assertStatus(403);

        $this->freshRequest(true);
        $admin = Fixtures::user('admin');
        $this->actingAs($admin)->post(route('admin.documents.verify', $doc))->assertRedirect();
        $this->assertDatabaseHas('doctor_documents', ['id' => $doc->id, 'status' => 'VERIFIED']);
    }

    public function test_rejecting_a_document_requires_a_reason(): void
    {
        $admin = Fixtures::user('admin');
        $app = $this->application();
        $doc = DoctorDocument::create(['application_id' => $app->id, 'doc_type' => 'identity_proof', 'file_path' => 'x', 'original_name' => 'f.pdf']);

        $this->actingAs($admin)->post(route('admin.documents.reject', $doc), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.documents.reject', $doc), ['reason' => 'Illegible scan'])->assertRedirect();
        $this->assertDatabaseHas('doctor_documents', ['id' => $doc->id, 'status' => 'REJECTED', 'rejection_reason' => 'Illegible scan']);
    }

    public function test_guest_cannot_download_a_document(): void
    {
        $app = $this->application();
        $doc = DoctorDocument::create(['application_id' => $app->id, 'doc_type' => 'identity_proof', 'file_path' => 'x', 'original_name' => 'f.pdf']);

        $this->get(route('admin.documents.download', $doc))->assertRedirectContains('/login');
    }
}
