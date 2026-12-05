<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\AuditLog;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Feature 4. */
class MedicineCatalogueTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function admin(): static
    {
        $this->freshRequest(true);

        return $this->actingAs(Fixtures::user('admin'));
    }

    private array $ok = ['name' => 'Fictimol', 'generic_name' => 'fictiparacetamol', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'category' => 'Analgesic', 'price' => '12.50', 'stock' => '40'];

    public function test_admin_can_add_view_edit_and_deactivate_with_audit_history(): void
    {
        $this->admin()->post(route('admin.medicines.store'), $this->ok)->assertRedirect();
        $m = Medicine::firstOrFail();
        $this->assertTrue($m->is_active);
        $this->assertSame('fictimol|500 mg|tablet', $m->dedupe_key);
        $this->admin()->get(route('admin.medicines.show', $m))->assertOk()->assertSee('Fictimol');
        $this->admin()->put(route('admin.medicines.update', $m), ['strength' => '650 mg'] + $this->ok)->assertRedirect()->assertSessionHas('status');
        $this->assertSame('650 mg', $m->refresh()->strength);
        $this->admin()->post(route('admin.medicines.deactivate', $m))->assertSessionHas('status');
        $this->assertFalse($m->refresh()->is_active);
        $this->assertNotNull($m->deactivated_at);
        $this->admin()->post(route('admin.medicines.reactivate', $m));
        $this->assertTrue($m->refresh()->is_active);
        $this->assertSame(['MEDICINE_CATALOGUE_CREATED', 'MEDICINE_CATALOGUE_UPDATED', 'MEDICINE_CATALOGUE_DEACTIVATED', 'MEDICINE_CATALOGUE_REACTIVATED'], AuditLog::where('module', 'Medicine Catalogue')->orderBy('id')->pluck('action')->all());
        $this->assertStringContainsString('fields=', AuditLog::where('action', 'MEDICINE_CATALOGUE_UPDATED')->value('description'));
    }

    public function test_confirmation_uses_the_csp_safe_data_attribute_not_an_inline_handler(): void
    {
        $this->admin()->post(route('admin.medicines.store'), $this->ok);
        $html = $this->admin()->get(route('admin.medicines.show', Medicine::firstOrFail()))->assertOk()->getContent();
        $this->assertStringContainsString('data-confirm="Deactivate this medicine?', $html);
        $this->assertStringNotContainsString('onsubmit=', $html);      // the CSP (script-src nonce, no unsafe-inline) would silently block it
    }

    public function test_validation_errors_are_reported(): void
    {
        $this->admin()->post(route('admin.medicines.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->admin()->post(route('admin.medicines.store'), ['dosage_form' => 'plasma'] + $this->ok)->assertSessionHasErrors('dosage_form');
        $this->admin()->post(route('admin.medicines.store'), ['price' => '-1'] + $this->ok)->assertSessionHasErrors('price');
        $this->admin()->post(route('admin.medicines.store'), ['strength' => '<script>'] + $this->ok)->assertSessionHasErrors('strength');
        $this->admin()->post(route('admin.medicines.store'), ['stock' => 'many'] + $this->ok)->assertSessionHasErrors('stock');
        $this->assertSame(0, Medicine::count());
    }

    public function test_exact_duplicates_are_refused_case_and_space_insensitively_but_other_strengths_are_allowed(): void
    {
        $this->admin()->post(route('admin.medicines.store'), $this->ok);
        $this->admin()->post(route('admin.medicines.store'), ['name' => '  FICTIMOL ', 'strength' => '500  MG'] + $this->ok)->assertSessionHasErrors('name');
        $this->admin()->post(route('admin.medicines.store'), ['strength' => '250 mg'] + $this->ok)->assertSessionHasNoErrors();
        $this->assertSame(2, Medicine::count());
        $second = Medicine::where('strength', '250 mg')->firstOrFail();
        $this->admin()->put(route('admin.medicines.update', $second), ['strength' => '500 mg'] + $this->ok)->assertSessionHasErrors('name');   // edit into a duplicate
        $this->assertSame('250 mg', $second->refresh()->strength);
    }

    public function test_the_database_itself_rejects_a_duplicate_key(): void
    {
        $this->admin()->post(route('admin.medicines.store'), $this->ok);
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('medicines')->insert(['name' => 'Other', 'dedupe_key' => 'fictimol|500 mg|tablet']);
    }

    public function test_search_and_filters(): void
    {
        $this->admin()->post(route('admin.medicines.store'), $this->ok);
        $this->admin()->post(route('admin.medicines.store'), ['name' => 'Fictisyrup', 'dosage_form' => 'syrup', 'strength' => '5 ml', 'generic_name' => 'x', 'category' => 'Cough'] + []);
        $b = Medicine::where('name', 'Fictisyrup')->firstOrFail();
        $this->admin()->post(route('admin.medicines.deactivate', $b));
        $this->admin()->get(route('admin.medicines.index', ['q' => 'fictip']))->assertSee('Fictimol')->assertDontSee('Fictisyrup');
        $this->admin()->get(route('admin.medicines.index', ['status' => 'inactive']))->assertSee('Fictisyrup')->assertDontSee('Fictimol');
        $this->admin()->get(route('admin.medicines.index', ['form' => 'tablet']))->assertSee('Fictimol')->assertDontSee('Fictisyrup');
        $this->admin()->get(route('admin.medicines.index', ['q' => '%']))->assertOk()->assertDontSee('Fictimol');     // wildcard is escaped
    }

    public function test_only_administrators_can_reach_the_screens(): void
    {
        [$clinic, $doctor, $patient] = ClinicalFixtures::visit();
        $m = ClinicalFixtures::medicine('Existing');
        $this->asDoctor($doctor, $clinic)->get(route('admin.medicines.index'))->assertForbidden();
        $this->asPatient($patient)->get(route('admin.medicines.index'))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->post(route('admin.medicines.store'), $this->ok)->assertForbidden();
        $this->asDoctor($doctor, $clinic)->post(route('admin.medicines.deactivate', $m))->assertForbidden();
        $this->assertTrue($m->refresh()->is_active);
        $this->get(route('logout'));
        $this->freshRequest(true);
        $this->get(route('admin.medicines.index'))->assertRedirect();      // guests are sent to log in
    }

    public function test_deactivated_medicines_leave_the_prescribing_search_and_cannot_be_newly_prescribed(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $m = ClinicalFixtures::medicine('Deactivatemol');
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => 'Deactiv']))->assertJsonCount(1);
        $this->admin()->post(route('admin.medicines.deactivate', $m));
        $this->asDoctor($doctor, $clinic)->getJson(route('doctor.medicines.search', ['q' => 'Deactiv']))->assertJsonCount(0);
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Placeholder']);
        $this->expectException(\App\Services\Clinical\ClinicalException::class);
        app(PrescriptionService::class)->addItem($rx, $doctor, $doctor->user, ['medicine_id' => $m->id, 'dosage' => '1', 'frequency' => 'od', 'duration' => '1d']);
    }

    public function test_catalogue_changes_never_alter_existing_prescriptions(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $m = ClinicalFixtures::medicine('Historicmol');
        $rx = ClinicalFixtures::draft($appt, $doctor, [$m]);
        $rx = app(PrescriptionService::class)->finalize($rx, $doctor, $doctor->user);
        $hash = $rx->content_hash;
        $this->admin()->put(route('admin.medicines.update', $m), ['name' => 'Renamedmol'] + $this->ok)->assertSessionHasNoErrors();
        $this->admin()->post(route('admin.medicines.deactivate', $m));
        $rx = Prescription::findOrFail($rx->id);
        $this->assertSame('Historicmol', $rx->prescriptionItems()->first()->medicine_name);
        $this->assertSame($hash, $rx->content_hash);
        $this->assertSame('ok', app(PrescriptionService::class)->verifyIntegrity($rx));
    }
}
