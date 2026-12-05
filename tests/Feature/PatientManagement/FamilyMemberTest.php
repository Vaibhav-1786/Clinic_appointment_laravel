<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Appointment;
use App\Models\FamilyMember;
use App\Services\Appointments\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class FamilyMemberTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-21';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    private function valid(array $o = []): array
    {
        return array_merge(['full_name' => 'Fictional Child', 'relationship' => 'Child', 'gender' => 'Female', 'dob' => '2018-03-04', 'mobile_number' => '9000033333', 'blood_group' => 'B+', 'allergies' => 'Eggs', 'emergency_contact' => '9000044444', 'address' => '2 Test Lane'], $o);
    }

    public function test_full_crud_lifecycle(): void
    {
        $p = Fixtures::patient();

        $this->asPatient($p)->get(route('patient.family.index'))->assertOk()->assertSee('No family members yet');
        $this->asPatient($p)->get(route('patient.family.create'))->assertOk();

        $this->asPatient($p)->post(route('patient.family.store'), $this->valid())->assertSessionHas('status');
        $m = FamilyMember::firstOrFail();
        $this->assertSame([$p->id, true, 'Fictional Child', 'Child', '9000033333'], [$m->patient_id, $m->is_active, $m->full_name, $m->relationship, $m->mobile_number]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $p->user_id, 'action' => 'FAMILY_MEMBER_ADDED']);

        $this->asPatient($p)->get(route('patient.family.index'))->assertSee('Fictional Child')->assertSee('Child');
        $this->asPatient($p)->get(route('patient.family.show', $m))->assertOk()->assertSee('Fictional Child')->assertSee('Eggs')->assertSee('9000033333');
        $this->asPatient($p)->get(route('patient.family.edit', $m))->assertOk()->assertSee('Fictional Child');

        $this->asPatient($p)->put(route('patient.family.update', $m), $this->valid(['full_name' => 'Renamed Child', 'relationship' => 'Sibling']))->assertRedirect(route('patient.family.show', $m));
        $this->assertSame(['Renamed Child', 'Sibling'], [$m->refresh()->full_name, $m->relationship]);

        $this->asPatient($p)->delete(route('patient.family.destroy', $m))->assertRedirect(route('patient.family.index'))->assertSessionHas('status');
        $this->assertFalse($m->refresh()->is_active);
        $this->assertDatabaseHas('family_members', ['id' => $m->id]);   // the row is never hard-deleted
        $this->assertDatabaseHas('audit_logs', ['user_id' => $p->user_id, 'action' => 'FAMILY_MEMBER_DELETED']);
        $this->asPatient($p)->get(route('patient.family.index'))->assertDontSee('Renamed Child')->assertSee('No family members yet');
        $this->asPatient($p)->get(route('patient.family.index', ['removed' => 1]))->assertSee('Renamed Child')->assertSee('Removed');
    }

    public function test_validation_follows_the_original_rules(): void
    {
        $p = Fixtures::patient();
        $post = fn (array $d) => $this->asPatient($p)->post(route('patient.family.store'), $d);

        $post([])->assertSessionHasErrors(['full_name', 'relationship']);
        $post($this->valid(['relationship' => 'Cousin']))->assertSessionHasErrors('relationship');
        $post($this->valid(['gender' => 'Robot']))->assertSessionHasErrors('gender');
        $post($this->valid(['mobile_number' => '12-34']))->assertSessionHasErrors('mobile_number');
        $post($this->valid(['mobile_number' => '123']))->assertSessionHasErrors('mobile_number');
        $post($this->valid(['dob' => '2031-01-01']))->assertSessionHasErrors('dob');
        $post($this->valid(['dob' => 'yesterday']))->assertSessionHasErrors('dob');
        $post($this->valid(['blood_group' => 'Q+']))->assertSessionHasErrors('blood_group');
        $post($this->valid(['full_name' => str_repeat('x', 151)]))->assertSessionHasErrors('full_name');
        $this->assertSame(0, FamilyMember::count());
        foreach (['Self', 'Child', 'Parent', 'Grandparent', 'Spouse', 'Sibling', 'Other'] as $rel) {
            $post($this->valid(['relationship' => $rel, 'full_name' => "Member $rel"]))->assertSessionHas('status');
        }
        $this->assertSame(7, FamilyMember::count());
    }

    public function test_ownership_and_state_cannot_be_forced_through_the_form(): void
    {
        $alice = Fixtures::patient();
        $bob = Fixtures::patient();

        $this->asPatient($alice)->post(route('patient.family.store'), $this->valid() + ['patient_id' => $bob->id, 'is_active' => 0, 'id' => 999]);
        $m = FamilyMember::firstOrFail();
        $this->assertSame([$alice->id, true], [$m->patient_id, $m->is_active]);

        $this->asPatient($alice)->put(route('patient.family.update', $m), $this->valid() + ['patient_id' => $bob->id, 'is_active' => 0]);
        $this->assertSame([$alice->id, true], [$m->refresh()->patient_id, $m->is_active]);
    }

    public function test_patients_cannot_reach_each_others_family_members(): void
    {
        $alice = Fixtures::patient();
        $bob = Fixtures::patient();
        $m = Fixtures::familyMember($alice, ['full_name' => 'Alice Child']);

        $this->asPatient($bob)->get(route('patient.family.show', $m))->assertForbidden()->assertDontSee('Alice Child');
        $this->asPatient($bob)->get(route('patient.family.edit', $m))->assertForbidden();
        $this->asPatient($bob)->put(route('patient.family.update', $m), $this->valid(['full_name' => 'Hacked']))->assertForbidden();
        $this->asPatient($bob)->delete(route('patient.family.destroy', $m))->assertForbidden();
        $this->asPatient($bob)->get(route('patient.family.index'))->assertDontSee('Alice Child');
        $this->asPatient($bob)->get(route('patient.family.index', ['removed' => 1]))->assertDontSee('Alice Child');
        $m->refresh();
        $this->assertSame(['Alice Child', true], [$m->full_name, $m->is_active]);
    }

    public function test_only_patients_can_use_family_pages_and_guests_are_redirected(): void
    {
        $clinic = Fixtures::clinic();
        $this->freshRequest(true);
        $this->get(route('patient.family.index'))->assertRedirectContains('/login');
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('patient.family.index'))->assertForbidden();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->post(route('patient.family.store'), $this->valid())->assertForbidden();
        $this->assertSame(0, FamilyMember::count());
    }

    public function test_removed_members_cannot_be_edited_booked_for_or_removed_twice(): void
    {
        [$clinic, $doctor, $p] = Fixtures::bookable();
        $m = Fixtures::familyMember($p);
        $this->asPatient($p)->delete(route('patient.family.destroy', $m));

        $this->asPatient($p)->get(route('patient.family.edit', $m))->assertNotFound();
        $this->asPatient($p)->put(route('patient.family.update', $m), $this->valid(['full_name' => 'Changed']))->assertSessionHas('error');
        $this->assertNotSame('Changed', $m->refresh()->full_name);
        $this->asPatient($p)->delete(route('patient.family.destroy', $m))->assertSessionHas('error');
        $this->asPatient($p)->post(route('patient.appointments.request'), ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'family_member_id' => $m->id])
            ->assertSessionHasErrors('requested_time');
        $this->asPatient($p)->get(route('patient.family.show', $m))->assertOk()->assertSee('Removed');   // history stays viewable
    }

    public function test_existing_appointments_keep_a_valid_reference_after_the_member_is_removed(): void
    {
        [$clinic, $doctor, $p] = Fixtures::bookable();
        $m = Fixtures::familyMember($p, ['full_name' => 'Kept Child']);
        $a = Fixtures::appointment($p, $doctor, $clinic, self::MON, '10:00:00');
        $a->forceFill(['family_member_id' => $m->id, 'booking_code' => 'APT-FAMILY01'])->save();

        $this->asPatient($p)->delete(route('patient.family.destroy', $m))->assertSessionHas('status');

        $a->refresh();
        $this->assertSame($m->id, $a->family_member_id);
        $this->assertSame('Kept Child', $a->familyMember->full_name);
        $this->asPatient($p)->get(route('appointments.show', $a))->assertOk()->assertSee('Kept Child')->assertSee($p->full_name);
        $this->asPatient($p)->get(route('appointments.slip', $a))->assertOk()->assertSee('Kept Child');
    }

    public function test_family_booking_is_shown_before_submission_and_associates_the_right_person(): void
    {
        [$clinic, $doctor, $p] = Fixtures::bookable();
        $m = Fixtures::familyMember($p, ['full_name' => 'Booked Child', 'relationship' => 'Child']);
        $rec = Fixtures::receptionist($clinic);

        $this->asPatient($p)->get(route('patient.appointments.create', ['family_member_id' => $m->id]))->assertOk()
            ->assertSee('data-family-summary', false)->assertSee('Booked Child (Child)')->assertSee('selected', false);

        $this->asPatient($p)->post(route('patient.appointments.request'), ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'family_member_id' => $m->id])->assertSessionHas('status');
        $req = \App\Models\AppointmentRequest::firstOrFail();
        $this->assertSame([$p->id, $m->id], [$req->patient_id, $req->family_member_id]);

        $appt = app(BookingService::class)->approveRequest($req, $rec->user, $rec->id);
        $this->assertSame([$p->id, $m->id, 'CONFIRMED'], [$appt->patient_id, $appt->family_member_id, $appt->status]);   // account holder stays the patient

        $this->asPatient($p)->get(route('appointments.show', $appt))->assertSee('Booked Child')->assertSee('booked by '.$p->full_name);
        $this->asPatient($p)->get(route('appointments.slip', $appt))->assertSee('Booked Child');
        $this->asReceptionist($rec)->get(route('receptionist.appointments.index', ['from' => '2030-01-01', 'to' => '2030-12-31']))->assertSee('Booked Child');
        $this->asPatient($p)->get(route('patient.family.show', $m))->assertSee('Dr. '.$doctor->full_name)->assertSee($appt->appointment_date->format('d M Y'));
    }

    public function test_booking_for_someone_elses_family_member_is_rejected(): void
    {
        [$clinic, $doctor, $alice] = Fixtures::bookable();
        $bob = Fixtures::patient();
        $bobsChild = Fixtures::familyMember($bob);

        $this->asPatient($alice)->post(route('patient.appointments.request'), ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'requested_date' => self::MON, 'requested_time' => '10:00', 'family_member_id' => $bobsChild->id])
            ->assertSessionHasErrors('requested_time');
        $this->assertSame(0, \App\Models\AppointmentRequest::count());
        $this->asPatient($alice)->post(route('patient.waitlist.store'), ['clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '11:00', 'family_member_id' => $bobsChild->id])
            ->assertSessionHas('error', 'Family member not found');
    }

    public function test_family_pages_escape_output_and_list_is_paginated(): void
    {
        $p = Fixtures::patient();
        Fixtures::familyMember($p, ['full_name' => '<script>alert(1)</script>']);
        foreach (range(1, 13) as $i) {
            Fixtures::familyMember($p, ['full_name' => sprintf('Member %02d', $i)]);
        }
        $r = $this->asPatient($p)->get(route('patient.family.index'))->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $r->getContent());
        $this->assertSame(12, $r->viewData('members')->count());
        $this->assertSame(14, $r->viewData('members')->total());
        $this->assertSame(2, $this->asPatient($p)->get(route('patient.family.index', ['page' => 2]))->viewData('members')->count());
    }

    public function test_family_member_model_itself_refuses_mass_assignment_of_ownership_and_status(): void
    {
        $m = new FamilyMember(['full_name' => 'X', 'relationship' => 'Child', 'patient_id' => 999, 'is_active' => false]);
        $this->assertNull($m->patient_id);
        $this->assertNull($m->is_active);
    }
}
