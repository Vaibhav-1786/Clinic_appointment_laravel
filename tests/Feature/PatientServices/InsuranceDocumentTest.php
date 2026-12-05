<?php

namespace Tests\Feature\PatientServices;

use App\Models\Document;
use App\Services\PatientExtras\InsuranceDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class InsuranceDocumentTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pdf(string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('policy.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n".$extra);
    }

    private function up(array $w, $profile, $file = null, array $over = [])
    {
        return $this->asPatient($w['patient'])->post(route('patient.insurance-docs.store'), $over + ['insurance_profile_id' => $profile->id, 'doc_type' => 'insurance:policy_card', 'file' => $file ?? $this->pdf()]);
    }

    public function test_valid_pdf_and_image_uploads_are_stored_privately_with_audit(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $this->up($w, $p, null, ['expires_on' => '2031-01-01'])->assertRedirect();
        $this->up($w, $p, UploadedFile::fake()->createWithContent('card.png', base64_decode(self::PNG)), ['doc_type' => 'insurance:id_proof'])->assertRedirect();

        $this->assertSame(2, Document::count());
        $d = Document::orderBy('id')->first();
        $this->assertSame('application/pdf', $d->mime_type);
        $this->assertSame($p->id, $d->insurance_profile_id);
        $this->assertMatchesRegularExpression('#^insurance/'.$w['patient']->id.'/[0-9a-f-]{36}\.pdf$#', $d->file_path);
        Storage::disk('local')->assertExists($d->file_path);
        $this->assertFalse(Storage::disk('public')->exists($d->file_path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'INSURANCE_DOC_UPLOADED']);
    }

    public function test_invalid_files_wrong_types_mismatched_extensions_size_and_foreign_profiles_are_refused(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $this->up($w, $p, UploadedFile::fake()->createWithContent('policy.pdf', "<?php echo 'pwn';"))->assertSessionHasErrors('file');
        $this->up($w, $p, UploadedFile::fake()->createWithContent('run.exe', "MZ\x90\x00\x03"))->assertSessionHasErrors('file');
        $this->up($w, $p, UploadedFile::fake()->createWithContent('card.pdf', base64_decode(self::PNG)))->assertSessionHasErrors('file');        // PNG bytes named .pdf
        $this->up($w, $p, UploadedFile::fake()->createWithContent('empty.pdf', ''))->assertSessionHasErrors('file');
        config(['clinicconnect.patient_extras.insurance_doc_max_bytes' => 100]);
        $this->up($w, $p, $this->pdf(str_repeat('A', 500)))->assertSessionHasErrors('file');
        config(['clinicconnect.patient_extras.insurance_doc_max_bytes' => 5242880]);
        $this->up($w, $p, null, ['doc_type' => 'bogus'])->assertSessionHasErrors('doc_type');
        $this->up($w, M10Fixtures::insurance(Fixtures::patient()))->assertNotFound();
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_downloads_are_limited_to_the_owner_and_receptionists_of_a_clinic_that_treats_the_patient(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $this->up($w, $p);
        $d = Document::firstOrFail();
        $url = route('insurance-docs.download', $d);

        $r = $this->asPatient($w['patient'])->get($url)->assertOk();
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->asReceptionist(Fixtures::receptionist($w['clinic']))->get($url)->assertOk();
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'INSURANCE_DOC_DOWNLOADED')->count());

        $this->asPatient(Fixtures::patient())->get($url)->assertNotFound();
        $this->asReceptionist(Fixtures::receptionist(Fixtures::clinic()))->get($url)->assertNotFound();           // clinic that never saw this patient
        $this->asDoctor($w['doctor'], $w['clinic'])->get($url)->assertNotFound();
        $this->asReceptionist(Fixtures::receptionist($w['clinic']))->get(route('receptionist.insurance-docs.patient', $w['patient']))->assertOk()->assertSee('not verified with the insurer');
        $this->asReceptionist(Fixtures::receptionist(Fixtures::clinic()))->get(route('receptionist.insurance-docs.patient', $w['patient']))->assertForbidden();
    }

    public function test_replacing_keeps_history_and_only_the_latest_is_active(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $this->up($w, $p);
        $old = Document::firstOrFail();
        $this->up($w, $p, $this->pdf('v2'), ['replaces' => $old->id, 'expires_on' => '2032-02-02'])->assertRedirect();

        $new = Document::orderByDesc('id')->first();
        $this->assertSame(2, $new->version_number);
        $this->assertSame($old->id, $new->parent_document_id);
        $this->assertTrue($new->is_latest);
        $this->assertFalse($old->refresh()->is_latest);
        $this->assertSame('archived', InsuranceDocumentService::status($old));
        Storage::disk('local')->assertExists($old->file_path);
        $this->up($w, $p, $this->pdf('v3'), ['replaces' => $old->id])->assertSessionHasErrors('file');         // already replaced
        $this->assertDatabaseCount('documents', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'INSURANCE_DOC_REPLACED']);
        $this->asPatient(Fixtures::patient())->post(route('patient.insurance-docs.store'), ['insurance_profile_id' => M10Fixtures::insurance(Fixtures::patient())->id, 'doc_type' => 'insurance:other', 'file' => $this->pdf(), 'replaces' => $new->id])->assertNotFound();
    }

    public function test_expiry_status_and_one_notification_per_state(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $mk = fn (?string $d) => Document::create(['patient_id' => $w['patient']->id, 'version_number' => 1, 'is_latest' => true, 'status' => 'active', 'uploaded_by' => $w['patient']->user_id,
            'doc_type' => 'insurance:other', 'file_path' => 'insurance/x/'.uniqid().'.pdf', 'insurance_profile_id' => $p->id, 'expires_on' => $d]);
        $none = $mk(null);
        $ok = $mk(now()->addDays(200)->toDateString());
        $soon = $mk(now()->addDays(10)->toDateString());
        $gone = $mk(now()->subDay()->toDateString());

        $this->assertSame(['no_expiry', 'valid', 'expiring_soon', 'expired'], array_map(fn ($d) => InsuranceDocumentService::status($d), [$none, $ok, $soon, $gone]));
        $svc = app(InsuranceDocumentService::class);
        $this->assertSame(2, $svc->notifyExpiries());
        $this->assertSame(0, $svc->notifyExpiries(), 'no repeat notification for the same document and state');
        $this->assertSame(1, DB::table('notifications')->where('type', 'insurance_doc_expired')->count());
        $this->assertSame(1, DB::table('notifications')->where('type', 'insurance_doc_expiring_soon')->count());
    }

    public function test_the_page_renders_and_does_not_claim_insurer_verification(): void
    {
        $w = M10Fixtures::world();
        $p = M10Fixtures::insurance($w['patient']);
        $this->up($w, $p);
        $this->asPatient($w['patient'])->get(route('patient.insurance-docs.index'))->assertOk()->assertSee('does not verify your policy')->assertSee('policy.pdf')->assertDontSee('Verified by insurer');
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('patient.insurance-docs.index'))->assertForbidden();
    }
}
