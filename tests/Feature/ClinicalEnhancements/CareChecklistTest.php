<?php

namespace Tests\Feature\ClinicalEnhancements;

use App\Models\CareChecklistEvent;
use App\Models\CareChecklistItem;
use App\Services\Clinical\CareChecklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\ClinicalFixtures;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Feature 3. */
class CareChecklistTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function add($t, $clinic, $doctor, $appt, array $o = []): void
    {
        $t->asDoctor($doctor, $clinic)->post(route('doctor.checklist.store', $appt), $o + ['item_text' => 'Review lab report', 'category' => 'medication']);
    }

    public function test_doctor_creates_items_tied_to_patient_appointment_and_clinic_with_pending_status_and_history(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt);
        $i = CareChecklistItem::firstOrFail();
        $this->assertSame('pending', $i->status);
        $this->assertSame([$patient->id, $appt->id, $clinic->id, $doctor->id], [$i->patient_id, $i->appointment_id, $i->clinic_id, $i->doctor_id]);
        $this->assertSame('created', $i->events()->firstOrFail()->event);
    }

    public function test_validation_rejects_blank_text_bad_category_and_overlong_text(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.store', $appt), ['item_text' => '', 'category' => 'medication'])->assertSessionHasErrors('item_text');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.store', $appt), ['item_text' => 'x', 'category' => 'nonsense'])->assertSessionHasErrors('category');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.store', $appt), ['item_text' => str_repeat('a', 256), 'category' => 'medication'])->assertSessionHasErrors('item_text');
        $this->assertSame(0, CareChecklistItem::count());
    }

    public function test_complete_records_time_and_responsible_user_skip_needs_a_reason_and_reopen_is_recorded(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt);
        $i = CareChecklistItem::firstOrFail();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertSessionHas('status');
        $i->refresh();
        $this->assertSame('completed', $i->status);
        $this->assertTrue($i->is_done);
        $this->assertNotNull($i->done_at);
        $this->assertSame($doctor->user_id, $i->status_changed_by_user_id);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertSessionHas('error');     // no-op change refused
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'pending'])->assertSessionHas('status');
        $this->assertFalse($i->refresh()->is_done);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'skipped', 'reason' => 'no'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'skipped', 'reason' => 'Patient declined'])->assertSessionHas('status');
        $this->assertSame('Patient declined', $i->refresh()->skipped_reason);
        $this->assertSame(['created', 'status_changed', 'status_changed', 'status_changed'], $i->events()->pluck('event')->all());
        $this->assertSame(['pending', 'completed', 'pending', 'skipped'], $i->events()->pluck('to_status')->all());
    }

    public function test_progress_excludes_skipped_items(): void
    {
        $mk = fn ($s) => (new CareChecklistItem)->forceFill(['status' => $s]);
        $items = collect([$mk('completed'), $mk('completed'), $mk('pending'), $mk('skipped')]);
        $p = CareChecklistService::progress($items);
        $this->assertSame([4, 2, 1, 1, 66], [$p['total'], $p['completed'], $p['pending'], $p['skipped'], $p['percent']]);
        $this->assertSame(0, CareChecklistService::progress([])['percent']);
    }

    public function test_history_is_preserved_edits_only_while_pending_and_events_are_append_only(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt);
        $i = CareChecklistItem::firstOrFail();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.checklist.update', $i), ['item_text' => 'Renamed', 'category' => 'follow_up'])->assertSessionHas('status');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'completed']);
        $this->asDoctor($doctor, $clinic)->put(route('doctor.checklist.update', $i), ['item_text' => 'Late rename', 'category' => 'follow_up'])->assertSessionHas('error');
        $this->assertSame('Renamed', $i->refresh()->item_text);
        $this->assertSame(3, $i->events()->count());
        $this->expectException(\App\Exceptions\ClinicalIntegrityException::class);
        CareChecklistEvent::firstOrFail()->delete();
    }

    public function test_another_doctor_a_patient_and_an_admin_cannot_read_or_change_items(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt);
        $i = CareChecklistItem::firstOrFail();
        $other = Fixtures::doctor($clinic);
        $this->asDoctor($other, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertForbidden();
        $this->asDoctor($other, $clinic)->put(route('doctor.checklist.update', $i), ['item_text' => 'x', 'category' => 'medication'])->assertForbidden();
        $this->asDoctor($other, $clinic)->post(route('doctor.checklist.store', $appt), ['item_text' => 'x', 'category' => 'medication'])->assertForbidden();
        $this->asPatient($patient)->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertForbidden();
        $this->assertSame('pending', $i->refresh()->status);
    }

    public function test_receptionist_can_handle_only_administrative_items_in_her_own_clinic(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt, ['item_text' => 'Collect insurance card', 'category' => 'administrative']);
        $this->add($this, $clinic, $doctor, $appt, ['item_text' => 'CLINICAL-ITEM-TEXT', 'category' => 'medication']);
        $admin = CareChecklistItem::where('category', 'administrative')->firstOrFail();
        $clin = CareChecklistItem::where('category', 'medication')->firstOrFail();
        $rec = Fixtures::receptionist($clinic);
        $this->asReceptionist($rec)->get(route('receptionist.checklist.show', $appt))->assertOk()->assertSee('Collect insurance card')->assertDontSee('CLINICAL-ITEM-TEXT');
        $this->asReceptionist($rec)->post(route('receptionist.checklist.status', $admin), ['status' => 'completed'])->assertSessionHas('status');
        $this->assertSame('receptionist', $admin->events()->reorder('id', 'desc')->first()->actor_role);
        $this->asReceptionist($rec)->post(route('receptionist.checklist.status', $clin), ['status' => 'completed'])->assertForbidden();
        $foreign = Fixtures::receptionist(Fixtures::clinic());
        $this->asReceptionist($foreign)->post(route('receptionist.checklist.status', $admin), ['status' => 'pending'])->assertForbidden();
        $this->asReceptionist($foreign)->get(route('receptionist.checklist.show', $appt))->assertForbidden();
    }

    public function test_cancelled_appointments_cannot_take_or_change_items_and_family_attribution_is_copied(): void
    {
        [$clinic, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $m = Fixtures::familyMember($patient);
        $appt->forceFill(['family_member_id' => $m->id])->save();
        $this->add($this, $clinic, $doctor, $appt);
        $i = CareChecklistItem::firstOrFail();
        $this->assertSame($m->id, $i->family_member_id);
        $appt->forceFill(['status' => 'CANCELLED'])->save();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.status', $i), ['status' => 'completed'])->assertSessionHas('error');
        $this->asDoctor($doctor, $clinic)->post(route('doctor.checklist.store', $appt), ['item_text' => 'x', 'category' => 'medication'])->assertSessionHas('error');
    }

    public function test_the_checklist_renders_progress_without_suggesting_anything(): void
    {
        [$clinic, $doctor, , $appt] = ClinicalFixtures::visit();
        $this->add($this, $clinic, $doctor, $appt);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.consultation.show', $appt))->assertOk()->assertSee('data-testid="checklist-progress"', false)->assertSee('the system never suggests treatment or tasks');
    }
}
