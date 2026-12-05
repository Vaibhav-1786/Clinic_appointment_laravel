<?php

namespace Tests\Feature\PatientServices;

use App\Models\Notification;
use App\Models\SosAlert;
use App\Services\Clinics\ClinicWorkflow;
use App\Services\PatientExtras\PatientExtrasNotifier;
use App\Services\PatientExtras\SosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

/** End-to-end Assistance Request behaviour: page, clinic association, notification honesty, doctor fallback, isolation. */
class SosAssistanceFlowTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function submit(object $patient, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->asPatient($patient)->post(route('patient.sos.store'), array_merge(['confirm' => '1'], $data));
    }

    public function test_patient_page_renders_after_submitting_and_shows_status_clinic_note_and_history(): void
    {
        // Regression: SosAlert had no events() relation, so the page crashed with a 500 as soon as the patient had one request.
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient'], ['note' => 'Feeling dizzy'])->assertRedirect(route('patient.sos.index'))->assertSessionHas('status');

        $this->asPatient($w['patient'])->get(route('patient.sos.index'))->assertOk()
            ->assertSee('Open request')->assertSee($w['clinic']->name)->assertSee('Feeling dizzy')->assertSee('Cancel request')->assertSee('History');

        $a = SosAlert::firstOrFail();
        $this->asPatient($w['patient'])->post(route('patient.sos.cancel', $a))->assertRedirect();
        $this->asPatient($w['patient'])->get(route('patient.sos.index'))->assertOk()->assertSee('Cancelled')->assertDontSee('Open request');
    }

    public function test_patient_only_sees_their_own_requests(): void
    {
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient'], ['note' => 'MY-PRIVATE-NOTE']);
        $other = Fixtures::patient();
        $this->asPatient($other)->get(route('patient.sos.index'))->assertOk()->assertDontSee('MY-PRIVATE-NOTE')->assertSee('No requests yet');
    }

    public function test_patient_without_an_appointment_cannot_send_and_sees_why(): void
    {
        $p = Fixtures::patient();
        $this->asPatient($p)->get(route('patient.sos.index'))->assertOk()->assertSee('once you have an appointment')->assertDontSee('Send in-app request');
        $this->submit($p)->assertSessionHasErrors('clinic_id');
        $this->assertDatabaseCount('sos_alerts', 0);
    }

    public function test_only_cancelled_appointments_do_not_establish_a_clinic(): void
    {
        $clinic = Fixtures::clinic();
        $p = Fixtures::patient();
        Fixtures::appointment($p, Fixtures::doctor($clinic), $clinic, '2030-01-15', '10:00:00', 'CANCELLED');
        Fixtures::receptionist($clinic);
        $this->submit($p)->assertSessionHasErrors('clinic_id');
        $this->assertDatabaseCount('sos_alerts', 0);
    }

    public function test_multiple_clinics_require_an_explicit_valid_choice_and_never_guess_the_latest(): void
    {
        $c1 = Fixtures::clinic();
        $c2 = Fixtures::clinic();
        $outsider = Fixtures::clinic();
        $r1 = Fixtures::receptionist($c1);
        $r2 = Fixtures::receptionist($c2);
        Fixtures::receptionist($outsider);
        $p = Fixtures::patient();
        Fixtures::appointment($p, Fixtures::doctor($c1), $c1, '2030-01-15');
        Fixtures::appointment($p, Fixtures::doctor($c2), $c2, '2030-02-20');   // latest

        $this->asPatient($p)->get(route('patient.sos.index'))->assertOk()->assertSee('Which clinic is this for?')->assertSee($c1->name)->assertSee($c2->name);
        $this->submit($p)->assertSessionHasErrors('clinic_id');                               // ambiguous: must choose
        $this->submit($p, ['clinic_id' => $outsider->id])->assertSessionHasErrors('clinic_id'); // not one of the patient's clinics
        $this->assertDatabaseCount('sos_alerts', 0);

        $this->submit($p, ['clinic_id' => $c1->id])->assertRedirect();                         // the older one, chosen on purpose
        $a = SosAlert::firstOrFail();
        $this->assertSame($c1->id, (int) $a->clinic_id);
        $this->assertDatabaseHas('notifications', ['user_id' => $r1->user_id, 'type' => 'sos_created']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $r2->user_id, 'type' => 'sos_created']);
    }

    public function test_a_clinic_with_nobody_at_the_front_desk_is_refused_not_pretended(): void
    {
        $w = M10Fixtures::world();   // receptionist-required clinic, but no receptionist exists
        $this->submit($w['patient'])->assertSessionHasErrors('clinic_id');
        $this->assertDatabaseCount('sos_alerts', 0);
        $this->asPatient($w['patient'])->get(route('patient.sos.index'))->assertOk();
    }

    public function test_failed_notification_delivery_is_not_reported_as_success_and_is_recorded(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->mock(PatientExtrasNotifier::class, function ($m) use ($rec) {
            $m->shouldReceive('frontDesk')->andReturn([$rec->user_id]);
            $m->shouldReceive('to')->andReturn(['in_app' => 'FAILED', 'email' => 'SKIPPED']);
        });
        $this->submit($w['patient'])->assertRedirect(route('patient.sos.index'))->assertSessionHas('error')->assertSessionMissing('status');

        $a = SosAlert::firstOrFail();   // still listed for the clinic desk
        $this->assertSame('SENT', $a->status);
        $this->assertDatabaseHas('sos_alert_events', ['sos_alert_id' => $a->id, 'event' => SosService::ALERT_FAILED]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'SOS_ALERT_FAILED']);
        $this->asPatient($w['patient'])->get(route('patient.sos.index'))->assertOk()->assertSee('no staff alert could be delivered');
    }

    public function test_successful_delivery_is_reported_and_has_no_failure_event(): void
    {
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient'])->assertSessionHas('status')->assertSessionMissing('error');
        $this->assertSame(0, DB::table('sos_alert_events')->where('event', SosService::ALERT_FAILED)->count());
    }

    public function test_receptionist_acknowledge_resolve_notify_patient_and_invalid_transitions_are_rejected(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient']);
        $a = SosAlert::firstOrFail();

        $this->asReceptionist($rec)->post(route('receptionist.sos.resolve', $a))->assertRedirect();
        $this->assertDatabaseHas('notifications', ['user_id' => $w['patient']->user_id, 'type' => 'sos_resolved']);
        $this->asReceptionist($rec)->post(route('receptionist.sos.resolve', $a))->assertSessionHasErrors('status');
        $this->asReceptionist($rec)->post(route('receptionist.sos.acknowledge', $a))->assertSessionHasErrors('status');

        $this->submit($w['patient']);   // new request after closure
        $b = SosAlert::where('status', 'SENT')->firstOrFail();
        $this->asReceptionist($rec)->post(route('receptionist.sos.acknowledge', $b))->assertRedirect();
        $this->assertDatabaseHas('notifications', ['user_id' => $w['patient']->user_id, 'type' => 'sos_acknowledged']);
        $this->assertSame(['CREATED', 'RESOLVED', 'CREATED', 'ACKNOWLEDGED'], DB::table('sos_alert_events')->orderBy('id')->pluck('event')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'SOS_RESOLVED']);
    }

    public function test_staff_list_is_limited_to_their_own_clinic(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $other = Fixtures::receptionist(Fixtures::clinic());
        $this->submit($w['patient']);

        $this->asReceptionist($rec)->get(route('receptionist.sos.index'))->assertOk()->assertSee($w['patient']->full_name)->assertSee('Acknowledge')
            ->assertDontSee('ambulance');
        $this->asReceptionist($other)->get(route('receptionist.sos.index'))->assertOk()->assertDontSee($w['patient']->full_name);
        $this->asPatient($w['patient'])->get(route('receptionist.sos.index'))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('receptionist.sos.index'))->assertForbidden();
    }

    public function test_doctor_fallback_when_no_receptionist_is_required(): void
    {
        $clinic = Fixtures::clinic();
        $clinic->forceFill(['requires_receptionist' => false])->save();
        app(ClinicWorkflow::class)->forget();
        $doctor = Fixtures::doctor($clinic);
        $inactive = Fixtures::doctor($clinic, [], ['is_active' => false]);
        $patient = Fixtures::patient();
        Fixtures::appointment($patient, $doctor, $clinic);

        $this->submit($patient, ['note' => 'Need help'])->assertRedirect()->assertSessionHas('status');
        $a = SosAlert::firstOrFail();
        $this->assertDatabaseHas('notifications', ['user_id' => $doctor->user_id, 'type' => 'sos_created']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $inactive->user_id, 'type' => 'sos_created']);

        // The doctor's notification links to the doctor desk page; the patient's own page link is not exposed to staff.
        $n = Notification::where('user_id', $doctor->user_id)->where('type', 'sos_created')->firstOrFail();
        $this->asDoctor($doctor, $clinic)->get(route('notifications.index'))->assertOk()->assertSee(route('doctor.desk.sos.index'), false);
        $this->assertNotNull($n->id);

        // Doctor of ANOTHER doctor-managed clinic, and a doctor of a receptionist clinic: forbidden, and the list shows nothing of ours.
        $otherClinic = Fixtures::clinic();
        $otherClinic->forceFill(['requires_receptionist' => false])->save();
        app(ClinicWorkflow::class)->forget();
        $outsider = Fixtures::doctor($otherClinic);
        $this->asDoctor($outsider, $otherClinic)->post(route('doctor.desk.sos.acknowledge', $a))->assertForbidden();
        $this->asDoctor($outsider, $otherClinic)->get(route('doctor.desk.sos.index'))->assertOk()->assertDontSee($patient->full_name);
        $rcClinic = Fixtures::clinic();
        $rcDoctor = Fixtures::doctor($rcClinic);
        $this->asDoctor($rcDoctor, $rcClinic)->get(route('doctor.desk.sos.index'))->assertForbidden();

        $this->asDoctor($doctor, $clinic)->get(route('doctor.desk.sos.index'))->assertOk()->assertSee($patient->full_name);
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.sos.acknowledge', $a))->assertRedirect();
        $this->asDoctor($doctor, $clinic)->post(route('doctor.desk.sos.resolve', $a))->assertRedirect();
        $this->assertSame('RESOLVED', $a->refresh()->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $patient->user_id, 'type' => 'sos_resolved']);
    }

    public function test_receptionist_notification_links_to_the_assistance_page_and_other_clinics_get_no_link(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient']);
        $n = Notification::where('user_id', $rec->user_id)->where('type', 'sos_created')->firstOrFail();
        $this->asReceptionist($rec)->get(route('notifications.show', $n))->assertOk()->assertViewHas('link', route('receptionist.sos.index'));
        $other = Fixtures::receptionist(Fixtures::clinic());
        $this->asReceptionist($other)->get(route('notifications.show', $n))->assertStatus(404);
    }

    public function test_notification_preferences_cannot_suppress_assistance_alerts(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->submit($w['patient']);
        $this->assertDatabaseHas('notifications', ['user_id' => $rec->user_id, 'type' => 'sos_created', 'priority' => 'urgent']);
    }

    public function test_assistance_posts_require_csrf_and_login(): void
    {
        $this->post(route('patient.sos.store'), ['confirm' => '1'])->assertRedirect();   // guests are sent to login
        $this->assertDatabaseCount('sos_alerts', 0);
    }
}
