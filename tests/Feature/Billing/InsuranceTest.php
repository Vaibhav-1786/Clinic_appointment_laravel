<?php

namespace Tests\Feature\Billing;

use App\Models\InsuranceProfile;
use App\Services\Billing\BillingException;
use App\Services\Billing\InsuranceService;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Fixtures;
use Tests\TestCase;

class InsuranceTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function form(array $over = []): array
    {
        return $over + ['provider' => 'Fictional Health Cover', 'policy_number' => 'POL-998877', 'member_id' => 'MEM-4455', 'policy_type' => 'Individual', 'valid_from' => '2030-01-01', 'valid_until' => '2031-01-01', 'coverage_percent' => '80'];
    }

    public function test_a_patient_adds_edits_and_views_a_policy(): void
    {
        $w = B::world();
        $this->asPatient($w['patient'])->post(route('patient.insurance.store'), $this->form())->assertRedirect(route('patient.insurance.index'));
        $p = InsuranceProfile::query()->where('patient_id', $w['patient']->id)->firstOrFail();
        $this->assertTrue((bool) $p->is_primary, 'the first policy becomes primary');
        $this->asPatient($w['patient'])->put(route('patient.insurance.update', $p), $this->form(['provider' => 'Renamed Cover', 'coverage_percent' => '60']))->assertRedirect(route('patient.insurance.index'));
        $this->assertSame('Renamed Cover', $p->fresh()->provider);
        $html = $this->asPatient($w['patient'])->get(route('patient.insurance.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Renamed Cover', $html);
        $this->assertStringContainsString('8877', $html);                        // last 4 of POL-998877
        $this->assertStringNotContainsString('POL-998877', $html, 'the full policy number is never shown in the list');
    }

    public function test_policy_numbers_are_encrypted_at_rest_and_decrypted_through_the_model(): void
    {
        $w = B::world();
        $p = app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $raw = DB::table('insurance_profiles')->where('id', $p->id)->first();
        $this->assertStringNotContainsString('POL-998877', $raw->policy_number);
        $this->assertStringNotContainsString('MEM-4455', $raw->member_id);
        $this->assertSame('POL-998877', $p->fresh()->policy_number);
        $this->assertSame(str_repeat('•', 6).'8877', $p->fresh()->maskedPolicyNumber());
    }

    public function test_legacy_plaintext_rows_still_read_and_the_command_encrypts_them(): void
    {
        $w = B::world();
        $id = DB::table('insurance_profiles')->insertGetId(['patient_id' => $w['patient']->id, 'provider' => 'Old Insurer', 'policy_number' => 'LEGACY-12345', 'policy_type' => 'Individual']);
        $this->assertSame('LEGACY-12345', InsuranceProfile::query()->findOrFail($id)->policy_number);
        $this->artisan('billing:encrypt-insurance', ['--dry-run' => true])->expectsOutputToContain('Would encrypt 1')->assertSuccessful();
        $this->assertSame('LEGACY-12345', DB::table('insurance_profiles')->where('id', $id)->value('policy_number'));
        $this->artisan('billing:encrypt-insurance')->expectsOutputToContain('Encrypted 1')->assertSuccessful();
        $this->assertNotSame('LEGACY-12345', DB::table('insurance_profiles')->where('id', $id)->value('policy_number'));
        $this->assertSame('LEGACY-12345', InsuranceProfile::query()->findOrFail($id)->policy_number);
        $this->artisan('billing:encrypt-insurance')->expectsOutputToContain('Encrypted 0')->assertSuccessful();
    }

    public function test_validation_rejects_bad_input(): void
    {
        $w = B::world();
        foreach ([$this->form(['provider' => '']), $this->form(['policy_number' => '<b>x</b>']), $this->form(['policy_type' => 'Magic']), $this->form(['valid_until' => '2029-01-01']),
            $this->form(['coverage_percent' => '150']), $this->form(['sum_insured' => '-5'])] as $bad) {
            $this->asPatient($w['patient'])->post(route('patient.insurance.store'), $bad)->assertSessionHasErrors();
        }
        $this->assertSame(0, InsuranceProfile::query()->count());
    }

    public function test_a_patient_cannot_read_edit_or_delete_anothers_policy(): void
    {
        $w = B::world();
        $other = Fixtures::patient();
        $mine = app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $this->asPatient($other)->get(route('patient.insurance.edit', $mine))->assertForbidden();
        $this->asPatient($other)->put(route('patient.insurance.update', $mine), $this->form(['provider' => 'Hijacked']))->assertForbidden();
        $this->asPatient($other)->post(route('patient.insurance.primary', $mine))->assertForbidden();
        $this->asPatient($other)->delete(route('patient.insurance.destroy', $mine))->assertForbidden();
        $this->assertSame('Fictional Health Cover', $mine->fresh()->provider);
    }

    public function test_mass_assignment_cannot_reassign_a_policy_to_another_patient(): void
    {
        $w = B::world();
        $other = Fixtures::patient();
        $this->asPatient($w['patient'])->post(route('patient.insurance.store'), $this->form(['patient_id' => $other->id, 'is_active' => 0]))->assertRedirect();
        $p = InsuranceProfile::query()->firstOrFail();
        $this->assertSame($w['patient']->id, $p->patient_id);
        $this->assertTrue((bool) $p->is_active);
        $this->asPatient($w['patient'])->put(route('patient.insurance.update', $p), $this->form(['patient_id' => $other->id]))->assertRedirect();
        $this->assertSame($w['patient']->id, $p->fresh()->patient_id);
    }

    public function test_a_family_member_must_belong_to_the_account_holder(): void
    {
        $w = B::world();
        $mine = Fixtures::familyMember($w['patient']);
        $theirs = Fixtures::familyMember(Fixtures::patient());
        $this->asPatient($w['patient'])->post(route('patient.insurance.store'), $this->form(['family_member_id' => $theirs->id]))->assertSessionHas('error');
        $this->assertSame(0, InsuranceProfile::query()->count());
        $this->asPatient($w['patient'])->post(route('patient.insurance.store'), $this->form(['family_member_id' => $mine->id]))->assertRedirect(route('patient.insurance.index'));
        $this->assertSame($mine->id, InsuranceProfile::query()->firstOrFail()->family_member_id);
    }

    public function test_only_one_primary_policy_and_inactive_ones_cannot_be_primary(): void
    {
        $w = B::world();
        $svc = app(InsuranceService::class);
        $a = $svc->create($w['patient'], $w['patient']->user, $this->form());
        $b = $svc->create($w['patient'], $w['patient']->user, $this->form(['provider' => 'Second']));
        $this->assertTrue((bool) $a->fresh()->is_primary);
        $this->assertFalse((bool) $b->fresh()->is_primary);
        $svc->setPrimary($b, $w['patient']->user);
        $this->assertSame(1, InsuranceProfile::query()->where('patient_id', $w['patient']->id)->where('is_primary', 1)->count());
        $this->assertTrue((bool) $b->fresh()->is_primary);
        $a->forceFill(['is_active' => 0])->save();
        $this->expectException(BillingException::class);
        $svc->setPrimary($a->fresh(), $w['patient']->user);
    }

    public function test_a_policy_used_on_an_invoice_is_deactivated_not_deleted(): void
    {
        $w = B::world();
        $svc = app(InsuranceService::class);
        $p = $svc->create($w['patient'], $w['patient']->user, $this->form());
        $inv = B::issued($w);
        app(InvoiceService::class)->linkInsurance($inv, $w['rec']->user, $p->id, 'CLM-2030/77');
        $this->assertSame('deactivated', $svc->remove($p, $w['patient']->user));
        $this->assertFalse((bool) $p->fresh()->is_active);
        $this->assertSame($p->id, $inv->fresh()->insurance_profile_id);
        $unused = $svc->create($w['patient'], $w['patient']->user, $this->form(['provider' => 'Unused']));
        $this->assertSame('deleted', $svc->remove($unused, $w['patient']->user));
        $this->assertNull(InsuranceProfile::query()->find($unused->id));
    }

    public function test_attaching_insurance_to_an_invoice_records_a_manual_claim_reference_only(): void
    {
        $w = B::world();
        $p = app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $inv = B::issued($w);
        $this->asReceptionist($w['rec'])->put(route('receptionist.billing.insurance', $inv), ['insurance_profile_id' => $p->id, 'claim_reference' => 'CLM-2030/77'])->assertSessionHas('status');
        $inv->refresh();
        $this->assertSame($p->id, $inv->insurance_profile_id);
        $this->assertSame('Fictional Health Cover', $inv->insurance_provider_snapshot);
        $this->assertSame('CLM-2030/77', $inv->insurance_claim_reference);
        $html = $this->asReceptionist($w['rec'])->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringContainsString('does not verify coverage', $html);
        $this->assertStringNotContainsString('POL-998877', $html);
        $this->asReceptionist($w['rec'])->put(route('receptionist.billing.insurance', $inv), ['insurance_profile_id' => $p->id, 'claim_reference' => 'bad<script>'])->assertSessionHas('error');
    }

    public function test_another_patients_policy_cannot_be_attached_to_an_invoice(): void
    {
        $w = B::world();
        $stranger = Fixtures::patient();
        $foreign = app(InsuranceService::class)->create($stranger, $stranger->user, $this->form(['provider' => 'Stranger Cover']));
        $inv = B::issued($w);
        $this->asReceptionist($w['rec'])->put(route('receptionist.billing.insurance', $inv), ['insurance_profile_id' => $foreign->id])->assertSessionHas('error');
        $this->assertNull($inv->fresh()->insurance_profile_id);
    }

    public function test_front_desk_sees_masked_policies_for_clinic_patients_only(): void
    {
        $w = B::world();
        app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $html = $this->asReceptionist($w['rec'])->get(route('receptionist.patients.insurance', $w['patient']))->assertOk()->getContent();
        $this->assertStringContainsString('8877', $html);
        $this->assertStringNotContainsString('POL-998877', $html);
        $w2 = B::world();
        $this->asReceptionist($w2['rec'])->get(route('receptionist.patients.insurance', $w['patient']))->assertForbidden();
    }

    public function test_doctors_and_admins_cannot_see_insurance_details_anywhere(): void
    {
        $w = B::world();
        $p = app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $inv = B::issued($w);
        app(InvoiceService::class)->linkInsurance($inv, $w['rec']->user, $p->id, null);
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('receptionist.patients.insurance', $w['patient']))->assertForbidden();
        $html = $this->asDoctor($w['doctor'], $w['clinic'])->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringNotContainsString('Fictional Health Cover', $html);
        $this->freshRequest(true);
        $html = $this->actingAs($w['admin'])->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringNotContainsString('Fictional Health Cover', $html);
        $this->freshRequest(true);
        $this->actingAs($w['admin'])->get(route('receptionist.patients.insurance', $w['patient']))->assertForbidden();
    }

    public function test_the_patient_sees_their_insurance_on_their_own_invoice(): void
    {
        $w = B::world();
        $p = app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $inv = B::issued($w);
        app(InvoiceService::class)->linkInsurance($inv, $w['rec']->user, $p->id, 'CLM-1');
        $this->asPatient($w['patient'])->get(route('invoices.show', $inv))->assertOk()->assertSee('Fictional Health Cover')->assertSee('CLM-1');
    }

    public function test_insurance_audit_entries_never_contain_policy_numbers(): void
    {
        $w = B::world();
        app(InsuranceService::class)->create($w['patient'], $w['patient']->user, $this->form());
        $log = DB::table('audit_logs')->get()->map(fn ($r) => json_encode($r))->implode(' ');
        $this->assertStringContainsString('INSURANCE_CREATED', $log);
        $this->assertStringNotContainsString('POL-998877', $log);
        $this->assertStringNotContainsString('MEM-4455', $log);
    }
}
