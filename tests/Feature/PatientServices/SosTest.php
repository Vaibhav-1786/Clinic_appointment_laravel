<?php

namespace Tests\Feature\PatientServices;

use App\Models\SosAlert;
use App\Services\PatientExtras\SosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class SosTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function send(array $w): void
    {
        $this->asPatient($w['patient'])->post(route('patient.sos.store'), ['confirm' => '1', 'note' => 'Feeling dizzy'])->assertRedirect(route('patient.sos.index'));
    }

    public function test_page_states_the_limits_clearly(): void
    {
        $w = M10Fixtures::world();
        $this->asPatient($w['patient'])->get(route('patient.sos.index'))->assertOk()->assertSee('call your local emergency number')->assertSee('not a call to emergency services')->assertSee('not guaranteed')
            ->assertDontSee('ambulance is on the way')->assertDontSee('help is coming');
    }

    public function test_creating_a_request_records_history_notifies_clinic_receptionists_and_collects_no_location(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $elsewhere = Fixtures::receptionist(Fixtures::clinic());
        $this->send($w);

        $a = SosAlert::firstOrFail();
        $this->assertSame('SENT', $a->status);
        $this->assertSame($w['clinic']->id, $a->clinic_id);
        $this->assertNull($a->latitude);
        $this->assertNull($a->longitude);
        $this->assertDatabaseHas('sos_alert_events', ['sos_alert_id' => $a->id, 'event' => 'CREATED', 'actor_role' => 'patient']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'SOS_CREATED']);
        $this->assertDatabaseHas('notifications', ['user_id' => $rec->user_id, 'type' => 'sos_created']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $elsewhere->user_id, 'type' => 'sos_created']);
    }

    public function test_confirmation_is_required_and_duplicates_are_not_created(): void
    {
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $this->asPatient($w['patient'])->post(route('patient.sos.store'), [])->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('sos_alerts', 0);
        $this->send($w);
        $this->send($w);
        $this->assertDatabaseCount('sos_alerts', 1);
        $this->assertSame(1, DB::table('sos_alert_events')->where('event', 'CREATED')->count());
    }

    public function test_staff_acknowledge_and_resolve_only_for_their_own_clinic_and_only_receptionists(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->send($w);
        $a = SosAlert::firstOrFail();

        $this->asReceptionist(Fixtures::receptionist(Fixtures::clinic()))->post(route('receptionist.sos.acknowledge', $a))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->post(route('receptionist.sos.acknowledge', $a))->assertForbidden();
        $this->asPatient($w['patient'])->post(route('receptionist.sos.acknowledge', $a))->assertForbidden();
        $this->assertSame('SENT', $a->refresh()->status);

        $this->asReceptionist($rec)->get(route('receptionist.sos.index'))->assertOk()->assertSee($w['patient']->full_name)->assertSee('in-app requests only');
        $this->asReceptionist($rec)->post(route('receptionist.sos.acknowledge', $a), ['note' => 'Calling the patient'])->assertRedirect();
        $this->assertSame('ACKNOWLEDGED', $a->refresh()->status);
        $this->assertSame($rec->user_id, $a->acknowledged_by_user_id);
        $this->asReceptionist($rec)->post(route('receptionist.sos.resolve', $a))->assertRedirect();
        $this->assertSame('RESOLVED', $a->refresh()->status);
        $this->assertNull($a->open_key);
        $this->assertSame(['CREATED', 'ACKNOWLEDGED', 'RESOLVED'], DB::table('sos_alert_events')->orderBy('id')->pluck('event')->all());
        $this->assertDatabaseHas('notifications', ['user_id' => $w['patient']->user_id, 'type' => 'sos_resolved']);
    }

    public function test_transitions_are_enforced_and_a_new_request_is_possible_after_closure(): void
    {
        $w = M10Fixtures::world();
        $rec = Fixtures::receptionist($w['clinic']);
        $this->send($w);
        $a = SosAlert::firstOrFail();
        $this->asReceptionist($rec)->post(route('receptionist.sos.resolve', $a))->assertRedirect();
        $this->asReceptionist($rec)->post(route('receptionist.sos.acknowledge', $a))->assertSessionHasErrors('status');
        $this->asPatient($w['patient'])->post(route('patient.sos.cancel', $a))->assertSessionHasErrors('status');
        $this->send($w);
        $this->assertDatabaseCount('sos_alerts', 2);
    }

    public function test_patient_can_cancel_only_their_own_open_request(): void
    {
        $w = M10Fixtures::world();
        Fixtures::receptionist($w['clinic']);
        $this->send($w);
        $a = SosAlert::firstOrFail();
        $this->asPatient(Fixtures::patient())->post(route('patient.sos.cancel', $a))->assertForbidden();
        $this->asPatient($w['patient'])->post(route('patient.sos.cancel', $a))->assertRedirect();
        $this->assertSame('CANCELLED', $a->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'SOS_CANCELLED']);
        $this->assertDatabaseCount('sos_alerts', 1);
    }

    public function test_a_patient_without_any_clinic_relationship_is_refused_and_nothing_is_created(): void
    {
        $p = Fixtures::patient();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(SosService::class)->create($p, $p->user);
        } finally {
            $this->assertDatabaseCount('sos_alerts', 0);
            $this->assertSame(0, DB::table('notifications')->where('type', 'sos_created')->count());
        }
    }

    public function test_sos_posts_are_rate_limited(): void
    {
        $w = M10Fixtures::world();
        for ($i = 0; $i < 6; $i++) {
            $this->asPatient($w['patient'])->post(route('patient.sos.store'), []);
        }
        $this->asPatient($w['patient'])->post(route('patient.sos.store'), [])->assertStatus(429);
    }
}
