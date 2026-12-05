<?php

namespace Tests\Feature\ClinicalRecords;

use App\Exceptions\ClinicalIntegrityException;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Services\Clinical\Interactions\InteractionProvider;
use App\Services\Clinical\PrescriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\TestCase;

class PrescriptionWorkflowTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function item(array $o = []): array
    {
        return array_merge(['medicine_name' => 'Paracetamol 500 mg', 'dosage' => '500 mg', 'frequency' => '1-1-1', 'duration' => '3 days', 'before_after_food' => 'after', 'quantity' => 9], $o);
    }

    public function test_full_happy_path_draft_items_finalize_hash_and_print(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.store', $appt))->assertSessionHas('status');
        $rx = Prescription::firstOrFail();
        $this->assertSame('draft', $rx->status);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.store', $appt));   // reuse, not duplicate
        $this->assertSame(1, Prescription::count());

        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.items.store', $rx), $this->item())->assertSessionHas('status');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.prescriptions.update', $rx), ['diagnosis_text' => 'Fever', 'notes' => 'Rest and fluids'])->assertSessionHas('status');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx))->assertSessionHas('status');

        $rx->refresh();
        $this->assertSame('finalized', $rx->status);
        $this->assertNotNull($rx->finalized_at);
        $this->assertSame($doctor->user_id, $rx->finalized_by_user_id);
        $this->assertSame(64, strlen($rx->content_hash));
        $this->assertSame('clear', $rx->interaction_status);
        $this->assertSame('ok', $this->app->make(PrescriptionService::class)->verifyIntegrity($rx));

        $this->asPatient($patient)->get(route('prescriptions.show', $rx))->assertOk()->assertSee('Paracetamol 500 mg')->assertSee('Rest and fluids');
        $this->asPatient($patient)->get(route('prescriptions.print', $rx))->assertOk();
    }

    public function test_finalize_requires_at_least_one_item(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, []);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx))->assertSessionHas('error');
        $this->assertSame('draft', $rx->fresh()->status);
    }

    public function test_item_validation_duplicates_and_limits(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, []);
        $url = route('doctor.prescriptions.items.store', $rx);
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['medicine_name' => '']))->assertSessionHasErrors('medicine_name');
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['quantity' => 0]))->assertSessionHasErrors('quantity');
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['before_after_food' => 'whenever']))->assertSessionHasErrors('before_after_food');
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['medicine_id' => 99999]))->assertSessionHasErrors('medicine_id');
        $this->asDoctor($doctor, $clinic)->post($url, $this->item());
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['medicine_name' => 'PARACETAMOL 500 MG']))->assertSessionHas('error');
        $this->assertSame(1, $rx->prescriptionItems()->count());

        for ($i = 0; $i < PrescriptionService::MAX_ITEMS - 1; $i++) {
            $this->asDoctor($doctor, $clinic)->post($url, $this->item(['medicine_name' => "Drug $i"]));
        }
        $this->assertSame(PrescriptionService::MAX_ITEMS, $rx->prescriptionItems()->count());
        $this->asDoctor($doctor, $clinic)->post($url, $this->item(['medicine_name' => 'One too many']))->assertSessionHas('error');
    }

    public function test_catalogue_selection_fills_name_and_links_medicine(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $m = ClinicalFixtures::medicine('Cetirizine');
        $rx = ClinicalFixtures::draft($appt, $doctor, []);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.items.store', $rx), ['medicine_id' => $m->id, 'dosage' => '10 mg']);
        $item = PrescriptionItem::firstOrFail();
        $this->assertSame($m->id, $item->medicine_id);
        $this->assertSame('Cetirizine', $item->medicine_name);
    }

    public function test_severe_interaction_blocks_finalization_until_acknowledged_with_a_reason_and_is_stored(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $w = ClinicalFixtures::medicine('Warfarin');
        $a = ClinicalFixtures::medicine('Aspirin');
        ClinicalFixtures::interaction($w, $a, 'severe', 'Bleeding risk.');
        $rx = ClinicalFixtures::draft($appt, $doctor, [$w, $a]);
        $url = route('doctor.prescriptions.finalize', $rx);

        $this->asDoctor($doctor, $clinic)->post($url)->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post($url, ['acknowledge' => 1])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post($url, ['acknowledge' => 1, 'ack_reason' => 'short'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post($url, ['ack_reason' => 'Monitored INR weekly, benefit outweighs risk'])->assertSessionHas('error');   // reason without the confirmation
        $this->assertSame('draft', $rx->fresh()->status);

        $this->asDoctor($doctor, $clinic)->post($url, ['acknowledge' => 1, 'ack_reason' => 'Monitored INR weekly, benefit outweighs risk'])->assertSessionHas('status');
        $rx->refresh();
        $this->assertSame('finalized', $rx->status);
        $this->assertSame('warnings', $rx->interaction_status);
        $this->assertSame('severe', $rx->interaction_snapshot['interactions'][0]['severity']);
        $this->assertSame('Monitored INR weekly, benefit outweighs risk', $rx->interaction_ack_reason);
    }

    public function test_provider_outage_blocks_silent_finalization_and_is_recorded_when_acknowledged(): void
    {
        $this->app->bind(InteractionProvider::class, fn () => new class implements InteractionProvider {
            public function key(): string { return 'down'; }
            public function label(): string { return 'down'; }
            public function find(array $drugs): array { throw new RuntimeException('timeout'); }
        });
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertSee('Check unavailable')->assertDontSee('No interactions found');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx))->assertSessionHas('error');
        $this->assertSame('draft', $rx->fresh()->status);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx), ['acknowledge' => 1, 'ack_reason' => 'Checked manually in BNF'])->assertSessionHas('status');
        $this->assertSame('unavailable', $rx->fresh()->interaction_status);
    }

    public function test_clinician_always_sees_demo_only_and_allergy_limitation_notices_and_allergy_alone_needs_acknowledgement(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $patient->forceFill(['allergies' => 'Penicillin'])->save();
        $m = ClinicalFixtures::medicine('Amoxicillin');
        $m->forceFill(['allergen_tags' => 'penicillin'])->save();
        $rx = ClinicalFixtures::draft($appt, $doctor, [$m]);

        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()
            ->assertSee('Demonstration data only')->assertSee('not production-grade medication safety')->assertSee('Allergy screening limits')->assertSee('No alert does not mean no allergy risk');

        $url = route('doctor.prescriptions.finalize', $rx);
        $this->asDoctor($doctor, $clinic)->post($url)->assertSessionHas('error');
        $this->assertSame('draft', $rx->fresh()->status, 'an allergy alert cannot be bypassed silently');
        $this->asDoctor($doctor, $clinic)->post($url, ['acknowledge' => 1, 'ack_reason' => 'Tolerated before, supervised dose'])->assertSessionHas('status');
        $this->assertSame('Tolerated before, supervised dose', $rx->fresh()->interaction_ack_reason);
    }

    public function test_finalized_prescription_is_immutable_through_every_path(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx));
        $rx->refresh();
        $item = $rx->prescriptionItems()->first();
        $hash = $rx->content_hash;

        // HTTP: every edit route is refused (policy 403: it is no longer a draft)
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.items.store', $rx), $this->item(['medicine_name' => 'Sneaky']))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.prescriptions.items.destroy', [$rx, $item]))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.prescriptions.update', $rx), ['notes' => 'changed'])->assertForbidden();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.prescriptions.discard', $rx))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx))->assertForbidden();

        // Service layer
        $svc = $this->app->make(PrescriptionService::class);
        foreach ([fn () => $svc->addItem($rx, $doctor, $doctor->user, $this->item(['medicine_name' => 'X'])), fn () => $svc->updateHeader($rx, $doctor, ['notes' => 'x']),
            fn () => $svc->finalize($rx, $doctor, $doctor->user), fn () => $svc->discardDraft($rx, $doctor, $doctor->user)] as $call) {
            try {
                $call();
                $this->fail('expected a refusal');
            } catch (\App\Services\Clinical\ClinicalException $e) {
                $this->assertSame(409, $e->status);
            }
        }

        // Model layer (defence in depth: even direct Eloquent writes are refused)
        $this->assertThrowsIntegrity(fn () => $rx->fill(['notes' => 'tampered'])->save());
        $this->assertThrowsIntegrity(fn () => $rx->forceFill(['diagnosis_text' => 'tampered'])->save());
        $this->assertThrowsIntegrity(fn () => $rx->fresh()->delete());
        $this->assertThrowsIntegrity(fn () => $item->fill(['dosage' => '999 mg'])->save());
        $this->assertThrowsIntegrity(fn () => $item->delete());
        $this->assertThrowsIntegrity(fn () => PrescriptionItem::create(['prescription_id' => $rx->id, 'medicine_name' => 'Added later']));

        $rx->refresh();
        $this->assertSame($hash, $rx->content_hash);
        $this->assertSame(1, $rx->prescriptionItems()->count());
        $this->assertSame('ok', $svc->verifyIntegrity($rx));
    }

    public function test_direct_database_tampering_is_detected_by_the_hash(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx));
        $svc = $this->app->make(PrescriptionService::class);
        $this->assertSame('ok', $svc->verifyIntegrity($rx->fresh()));

        \DB::table('prescription_items')->where('prescription_id', $rx->id)->update(['dosage' => '5000 mg']);   // bypasses Eloquent, like a rogue SQL session
        $this->assertSame('tampered', $svc->verifyIntegrity($rx->fresh()));
        $this->asDoctor($doctor, $clinic)->get(route('prescriptions.show', $rx))->assertOk()->assertSee('Integrity check FAILED');
    }

    public function test_cancel_keeps_the_record_needs_a_reason_and_is_final(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.cancel', $rx), ['reason' => 'Too early'])->assertForbidden();   // drafts are discarded, not cancelled
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.finalize', $rx));
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.cancel', $rx), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.cancel', $rx), ['reason' => 'Wrong patient dosage'])->assertSessionHas('status');
        $rx->refresh();
        $this->assertSame('cancelled', $rx->status);
        $this->assertSame('Wrong patient dosage', $rx->cancel_reason);
        $this->assertSame(1, $rx->prescriptionItems()->count(), 'cancelled prescriptions keep their content');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.cancel', $rx), ['reason' => 'again again'])->assertForbidden();
        $this->assertThrowsIntegrity(fn () => $rx->forceFill(['status' => 'finalized'])->save());   // cannot be resurrected
        $this->asPatient($patient)->get(route('prescriptions.show', $rx))->assertOk()->assertSee('cancelled');
    }

    public function test_draft_can_be_discarded_and_prescribing_is_closed_after_the_visit(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.prescriptions.discard', $rx))->assertRedirect();
        $this->assertSame(0, Prescription::count());
        $this->assertSame(0, PrescriptionItem::count());

        $appt->forceFill(['status' => 'COMPLETED'])->save();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.prescriptions.store', $appt))->assertSessionHas('error');
        $this->assertSame(0, Prescription::count());
    }

    public function test_sequential_double_finalize_second_attempt_is_refused_and_content_unchanged(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $svc = $this->app->make(PrescriptionService::class);
        $first = $svc->finalize($rx, $doctor, $doctor->user);
        $this->expectException(\App\Services\Clinical\ClinicalException::class);
        try {
            $svc->finalize($rx, $doctor, $doctor->user);
        } finally {
            $this->assertSame($first->content_hash, $rx->fresh()->content_hash);
        }
    }

    public function test_hash_depends_on_every_clinically_relevant_field(): void
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();
        $svc = $this->app->make(PrescriptionService::class);
        $rx = ClinicalFixtures::draft($appt, $doctor, ['Paracetamol']);
        $base = $svc->hashOf($rx->load('prescriptionItems'));
        $this->assertSame($base, $svc->hashOf($rx));
        $clone = fn (callable $mutate) => tap($rx->replicate(), function ($c) use ($rx, $mutate) { $c->id = $rx->id; $c->setRelation('prescriptionItems', $rx->prescriptionItems->map(fn ($i) => $i->replicate()->forceFill(['id' => $i->id]))); $mutate($c); });
        $this->assertNotSame($base, $svc->hashOf($clone(fn ($c) => $c->notes = 'x')));
        $this->assertNotSame($base, $svc->hashOf($clone(fn ($c) => $c->diagnosis_text = 'x')));
        $this->assertNotSame($base, $svc->hashOf($clone(fn ($c) => $c->prescriptionItems->first()->dosage = '2 tabs')));
        $this->assertNotSame($base, $svc->hashOf($clone(fn ($c) => $c->prescriptionItems->first()->quantity = 99)));
        $this->assertNotSame($base, $svc->hashOf($clone(fn ($c) => $c->patient_id = $c->patient_id + 1)));
    }

    private function assertThrowsIntegrity(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected ClinicalIntegrityException');
        } catch (ClinicalIntegrityException) {
            $this->addToAssertionCount(1);
        }
    }
}
