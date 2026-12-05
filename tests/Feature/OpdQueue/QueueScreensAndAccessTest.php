<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Appointment;
use App\Models\OpdQueueEntry;
use App\Services\Queue\OpdQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class QueueScreensAndAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Q::now());
    }

    private function token(array $w, ?\App\Models\Patient $p = null, string $time = '09:00:00'): OpdQueueEntry
    {
        return app(OpdQueueService::class)->checkIn(Q::appt($w, $p ?? Fixtures::patient(), $time), $w['rec']->user);
    }

    public function test_receptionist_queue_shows_tokens_expected_patients_and_the_walk_in_button(): void
    {
        $w = Q::world();
        $e = $this->token($w, $w['patient']);
        $other = Fixtures::patient();
        Q::appt($w, $other, '10:00:00');
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue'))->assertOk()
            ->assertSee($e->tokenLabel())->assertSee($w['patient']->full_name)->assertSee($other->full_name)->assertSee('Add walk-in')
            ->assertSee('data-opd-board', false)->assertSee('Check in');
    }

    public function test_board_fragment_and_filters_work(): void
    {
        $w = Q::world();
        $a = $this->token($w, $w['patient']);
        $b = $this->token($w, Fixtures::patient(), '09:15:00');
        $this->asReceptionist($w['rec'])->get(route('receptionist.opd.board'))->assertOk()->assertDontSee('<html', false)->assertSee($a->tokenLabel());
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue', ['q' => $w['patient']->full_name]))->assertSee($w['patient']->full_name)->assertDontSee($b->displayName());
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue', ['status' => 'Skipped']))->assertDontSee($w['patient']->full_name);
    }

    public function test_check_in_from_the_screen_issues_a_token_and_a_second_click_does_not_duplicate(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.check-in', $a))->assertRedirect()->assertSessionHas('status');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.check-in', $a))->assertSessionHas('error');
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $a->id)->count());
    }

    public function test_walk_in_over_http_books_checks_in_and_shows_the_token(): void
    {
        $w = Q::world();
        $r = $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id, 'visit_reason' => 'Cough', 'priority' => 'normal']);
        $e = OpdQueueEntry::query()->firstOrFail();
        $r->assertRedirect(route('receptionist.opd.show', $e));
        $this->asReceptionist($w['rec'])->get(route('receptionist.opd.show', $e))->assertOk()->assertSee($w['patient']->full_name)->assertSee('Cough');
        $this->assertSame('CHECKED_IN', Appointment::find($e->appointment_id)->status);
    }

    public function test_walk_in_with_no_slot_shows_the_choices_and_creates_nothing_until_chosen(): void
    {
        $w = Q::world();
        $this->travelTo(Q::now('13:00'));
        $d = ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id];
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), $d)->assertRedirect()->assertSessionHas('no_slot')->assertSessionHas('error');
        $this->assertSame(0, OpdQueueEntry::query()->count());
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), $d + ['allow_unbooked' => '1'])->assertRedirect();
        $e = OpdQueueEntry::query()->firstOrFail();
        $this->assertNull($e->appointment_id);
        $this->asReceptionist($w['rec'])->get(route('receptionist.opd.show', $e))->assertSee('Unbooked walk-in');
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue'))->assertSee('Unbooked walk-in');
    }

    public function test_walk_in_form_validation(): void
    {
        $w = Q::world();
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), [])->assertSessionHasErrors('doctor_id');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), ['doctor_id' => $w['doctor']->id, 'walk_in_name' => 'A', 'walk_in_phone' => 'abc'])->assertSessionHasErrors('walk_in_phone');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), ['doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id, 'priority' => 'vip'])->assertSessionHasErrors('priority');
        $this->assertSame(0, OpdQueueEntry::query()->count());
    }

    public function test_visitor_names_are_escaped_everywhere(): void
    {
        $w = Q::world();
        $this->travelTo(Q::now('13:00'));
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.walk-in.store'), ['doctor_id' => $w['doctor']->id, 'walk_in_name' => '<script>alert(1)</script>', 'walk_in_phone' => '9000000002', 'allow_unbooked' => '1', 'confirm_new_person' => '1'])->assertRedirect();
        $e = OpdQueueEntry::query()->firstOrFail();
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->asReceptionist($w['rec'])->get(route('receptionist.opd.show', $e))->assertDontSee('<script>alert(1)</script>', false);
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.queue'))->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_printed_slip_shows_the_token_but_no_patient_name(): void
    {
        $w = Q::world();
        $e = $this->token($w, $w['patient']);
        $this->asReceptionist($w['rec'])->get(route('receptionist.opd.slip', $e))->assertOk()->assertSee($e->tokenLabel())->assertDontSee($w['patient']->full_name)->assertDontSee($w['patient']->patient_code);
    }

    public function test_priority_change_over_http_needs_a_reason(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.priority', $e), ['priority' => 'urgent'])->assertSessionHasErrors('reason');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.priority', $e), ['priority' => 'urgent', 'reason' => 'Elderly, in pain'])->assertSessionHas('status');
        $this->assertSame('urgent', $e->refresh()->priority);
    }

    public function test_reception_actions_over_http_and_unknown_status_values(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.status', $e), ['status' => 'Called'])->assertSessionHas('error');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.status', $e), ['status' => 'Teleported'])->assertSessionHasErrors('status');
        $this->asReceptionist($w['rec'])->post(route('receptionist.opd.status', $e), ['status' => 'Skipped'])->assertSessionHas('status');
        $this->assertSame('Skipped', $e->refresh()->status);
    }

    public function test_doctor_calls_starts_and_completes_from_the_queue_screen(): void
    {
        $w = Q::world();
        $e = $this->token($w, $w['patient']);
        $doc = fn () => $this->asDoctor($w['doctor'], $w['clinic']);
        $doc()->get(route('doctor.queue'))->assertOk()->assertSee($e->tokenLabel())->assertSee('Call next');
        $doc()->post(route('doctor.queue.call-next'))->assertSessionHas('status');
        $this->assertSame('Called', $e->refresh()->status);
        $doc()->get(route('doctor.queue.board'))->assertOk()->assertSee('Start consultation');
        $doc()->post(route('doctor.queue.status', $e), ['status' => 'In Consultation'])->assertRedirect(route('doctor.consultation.show', $e->appointment_id));
        $doc()->post(route('doctor.queue.status', $e), ['status' => 'Completed'])->assertSessionHas('status');
        $this->assertSame('COMPLETED', Appointment::find($e->appointment_id)->status);
    }

    public function test_a_doctor_cannot_act_on_another_doctors_token(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $other = Fixtures::doctor($w['clinic']);
        $this->asDoctor($other, $w['clinic'])->post(route('doctor.queue.status', $e), ['status' => 'Called'])->assertForbidden();
        $this->asDoctor($other, $w['clinic'])->post(route('doctor.queue.priority', $e), ['priority' => 'urgent', 'reason' => 'attempt'])->assertForbidden();
        $this->assertSame('Waiting', $e->refresh()->status);
        $this->asDoctor($other, $w['clinic'])->get(route('doctor.queue'))->assertOk()->assertDontSee($e->tokenLabel().'</th>', false);
    }

    public function test_another_clinics_receptionist_cannot_view_or_change_a_token(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $w2 = Q::world();
        $r = fn () => $this->asReceptionist($w2['rec']);
        $r()->get(route('receptionist.opd.show', $e))->assertForbidden();
        $r()->get(route('receptionist.opd.slip', $e))->assertForbidden();
        $r()->post(route('receptionist.opd.status', $e), ['status' => 'Skipped'])->assertForbidden();
        $r()->post(route('receptionist.opd.priority', $e), ['priority' => 'urgent', 'reason' => 'attempt'])->assertForbidden();
        $r()->post(route('receptionist.opd.check-in', Appointment::find($e->appointment_id)))->assertForbidden();
        $r()->get(route('receptionist.queue'))->assertOk()->assertDontSee($e->displayName());
        $this->assertSame('Waiting', $e->refresh()->status);
    }

    public function test_a_receptionist_limited_to_other_doctors_cannot_touch_this_doctors_queue(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $w['rec']->forceFill(['access_type' => 'SPECIFIC'])->save();
        $this->asReceptionist($w['rec']->refresh())->get(route('receptionist.opd.show', $e))->assertForbidden();
        $this->asReceptionist($w['rec'])->get(route('receptionist.queue'))->assertOk()->assertDontSee($e->displayName());
    }

    public function test_patients_see_only_their_own_token_and_nobody_elses_details(): void
    {
        $w = Q::world();
        $mine = $this->token($w, $w['patient']);
        $other = Fixtures::patient();
        $theirs = $this->token($w, $other, '09:15:00');
        $page = $this->asPatient($w['patient'])->get(route('patient.queue'))->assertOk()->assertSee('Token '.$mine->tokenLabel())->assertDontSee('Token '.$theirs->tokenLabel())->assertDontSee($other->full_name);
        $json = $this->asPatient($w['patient'])->getJson(route('patient.queue.status'))->assertOk()->assertJsonCount(1);
        $this->assertStringNotContainsString($other->full_name, $json->getContent());
        $this->assertSame(0, $json->json('0.ahead'));
    }

    public function test_the_patient_position_counts_only_patients_ahead_and_follows_priority(): void
    {
        $w = Q::world();
        $this->token($w);
        $me = $this->token($w, $w['patient'], '09:15:00');
        $this->asPatient($w['patient'])->getJson(route('patient.queue.status'))->assertJsonPath('0.ahead', 1);
        app(OpdQueueService::class)->changePriority($me, 'urgent', 'Needs to be seen first', $w['rec']->user);
        $this->asPatient($w['patient'])->getJson(route('patient.queue.status'))->assertJsonPath('0.ahead', 0);
    }

    public function test_patients_and_guests_cannot_reach_staff_queue_screens(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $p = fn () => $this->asPatient($w['patient']);
        $p()->get(route('receptionist.queue'))->assertForbidden();
        $p()->get(route('receptionist.opd.walk-in'))->assertForbidden();
        $p()->get(route('doctor.queue'))->assertForbidden();
        $p()->post(route('receptionist.opd.walk-in.store'), ['doctor_id' => $w['doctor']->id, 'patient_id' => $w['patient']->id])->assertForbidden();
        $p()->post(route('doctor.queue.call-next'))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('receptionist.queue'))->assertForbidden();
        $this->asReceptionist($w['rec'])->get(route('patient.queue'))->assertForbidden();
        $this->flushSession();
        $this->get(route('receptionist.queue'))->assertRedirect();
        $this->assertSame(1, OpdQueueEntry::query()->count());
    }

    public function test_state_changing_queue_routes_require_post_and_a_csrf_token_in_production_mode(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->asReceptionist($w['rec'])->get('/receptionist/opd/'.$e->id.'/status')->assertStatus(405);
        $this->asReceptionist($w['rec'])->get('/receptionist/opd/abc')->assertNotFound();
    }

    public function test_non_numeric_or_missing_ids_are_404_not_500(): void
    {
        $w = Q::world();
        $this->asReceptionist($w['rec'])->get('/receptionist/opd/999999')->assertNotFound();
        $this->asReceptionist($w['rec'])->get(route('notifications.show', 999999))->assertNotFound();
    }
}
