<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Appointment;
use App\Models\OpdQueueEntry;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Queue\OpdQueueService;
use App\Services\Queue\WalkInNoSlotException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class OpdQueueTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private OpdQueueService $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Q::now());
        $this->queue = app(OpdQueueService::class);
    }

    private function token(array $w, string $time = '09:00:00', $patient = null, string $priority = 'normal'): OpdQueueEntry
    {
        $a = Q::appt($w, $patient ?? Fixtures::patient(), $time);

        return $this->queue->checkIn($a, $w['rec']->user, $priority);
    }

    public function test_check_in_issues_sequential_tokens_per_doctor_and_day(): void
    {
        $w = Q::world();
        $e1 = $this->token($w, '09:00:00');
        $e2 = $this->token($w, '09:15:00');
        $this->assertSame([1, 2], [$e1->number(), $e2->number()]);
        $this->assertSame('CHECKED_IN', Appointment::find($e1->appointment_id)->status);
        $this->assertSame('Waiting', $e1->status);
    }

    public function test_numbering_is_independent_for_each_doctor(): void
    {
        $w = Q::world();
        $other = Fixtures::doctor($w['clinic']);
        Fixtures::duration($other, 15);
        Fixtures::window($other, $w['clinic'], 0, '09:00:00', '12:00:00');
        $this->token($w);
        $a = Q::appt($w, Fixtures::patient(), '09:00:00', Q::TODAY, 'CONFIRMED', $other);
        $this->assertSame(1, $this->queue->checkIn($a, $w['rec']->user)->number());
    }

    public function test_numbering_restarts_on_a_new_day_and_is_isolated_between_clinics(): void
    {
        $w = Q::world();
        $this->token($w);
        $this->token($w, '09:15:00');
        $this->travelTo(Q::now('08:00')->addWeek());
        $a = Q::appt($w, Fixtures::patient(), '09:00:00', '2030-01-21');
        $this->assertSame(1, $this->queue->checkIn($a, $w['rec']->user)->number(), 'a new calendar day starts again at 1');

        $this->travelTo(Q::now('08:00'));
        $w2 = Q::world();
        $this->assertSame(1, $this->token($w2)->number(), 'another clinic and doctor has its own sequence');
    }

    public function test_checking_in_twice_never_creates_a_second_token(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        $e = $this->queue->checkIn($a, $w['rec']->user);
        try {
            $this->queue->checkIn($a->refresh(), $w['rec']->user);
            $this->fail('expected a conflict');
        } catch (BookingException $x) {
            $this->assertSame(BookingException::CONFLICT, $x->status);
        }
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $a->id)->count());
        $this->assertSame($e->id, OpdQueueEntry::query()->where('appointment_id', $a->id)->value('id'));
    }

    public function test_only_todays_appointments_can_be_checked_in(): void
    {
        $w = Q::world();
        $a = Q::appt($w, null, '09:00:00', '2030-01-21');
        $this->expectException(BookingException::class);
        $this->queue->checkIn($a, $w['rec']->user);
    }

    public function test_the_legacy_status_change_also_creates_the_token(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        app(BookingService::class)->changeStatus($a, 'CHECKED_IN', $w['rec']->user);
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $a->id)->where('status', 'Waiting')->count());
    }

    public function test_a_checked_in_appointment_without_a_token_is_repaired_not_duplicated(): void
    {
        $w = Q::world();
        $a = Q::appt($w, null, '09:00:00', Q::TODAY, 'CHECKED_IN');
        $e = $this->queue->checkIn($a, $w['rec']->user);
        $this->assertSame(1, $e->number());
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $a->id)->count());
    }

    public function test_cancelling_the_appointment_cancels_the_active_token_and_the_number_is_not_reused(): void
    {
        $w = Q::world();
        $e1 = $this->token($w);
        app(BookingService::class)->cancel(Appointment::find($e1->appointment_id), $w['rec']->user, 'reception', 'Changed mind');
        $this->assertSame('Cancelled', $e1->refresh()->status);
        $this->assertSame(2, $this->token($w, '09:15:00')->number());
    }

    public function test_call_next_prefers_priority_then_token_order(): void
    {
        $w = Q::world();
        $normal = $this->token($w, '09:00:00');
        $urgent = $this->token($w, '09:15:00', null, 'urgent');
        $this->assertSame($urgent->id, $this->queue->callNext($w['doctor'], $w['clinic']->id, $w['doctor']->user)->id);
        $this->assertSame('Waiting', $normal->refresh()->status);
    }

    public function test_call_next_with_nobody_waiting_is_a_clear_error(): void
    {
        $w = Q::world();
        $this->expectException(BookingException::class);
        $this->queue->callNext($w['doctor'], $w['clinic']->id, $w['doctor']->user);
    }

    public function test_only_one_patient_can_be_called_or_in_consultation_at_a_time(): void
    {
        $w = Q::world();
        $this->token($w, '09:00:00');
        $this->token($w, '09:15:00');
        $this->queue->callNext($w['doctor'], $w['clinic']->id, $w['doctor']->user);
        $this->expectException(BookingException::class);
        $this->queue->callNext($w['doctor'], $w['clinic']->id, $w['doctor']->user);
    }

    public function test_the_full_consultation_lifecycle_keeps_queue_and_appointment_in_step(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $doc = $w['doctor']->user;
        $this->queue->callNext($w['doctor'], $w['clinic']->id, $doc);
        $this->queue->transition($e->refresh(), 'In Consultation', $doc);
        $this->assertSame('IN_CONSULTATION', Appointment::find($e->appointment_id)->status);
        $this->queue->transition($e->refresh(), 'Completed', $doc);
        $this->assertSame('COMPLETED', Appointment::find($e->appointment_id)->status);
        $this->assertSame('Completed', $e->refresh()->status);
        $this->assertGreaterThanOrEqual(4, $e->history()->count());
    }

    public function test_invalid_transitions_and_wrong_roles_are_rejected(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        try {
            $this->queue->transition($e, 'Completed', $w['doctor']->user);
            $this->fail('Waiting cannot jump to Completed');
        } catch (BookingException $x) {
            $this->assertSame('Waiting', $e->refresh()->status);
        }
        $this->expectException(BookingException::class);
        $this->queue->transition($e, 'Called', $w['rec']->user);   // reception does not call patients in
    }

    public function test_skipped_patient_keeps_the_token_when_re_queued(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->queue->transition($e, 'Skipped', $w['rec']->user);
        $this->queue->transition($e->refresh(), 'Waiting', $w['rec']->user);
        $this->assertSame(1, $e->refresh()->number());
        $this->assertSame(1, OpdQueueEntry::query()->where('appointment_id', $e->appointment_id)->count());
    }

    public function test_no_show_from_the_queue_marks_the_appointment_no_show(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->queue->transition($e, 'No Show', $w['rec']->user);
        $this->assertSame('NO_SHOW', Appointment::find($e->appointment_id)->status);
    }

    public function test_priority_change_requires_a_reason_and_is_recorded(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        try {
            $this->queue->changePriority($e, 'urgent', ' ', $w['rec']->user);
            $this->fail('reason required');
        } catch (BookingException $x) {
            $this->assertSame('normal', $e->refresh()->priority);
        }
        $this->queue->changePriority($e, 'urgent', 'Chest discomfort reported at desk', $w['rec']->user);
        $this->assertSame('urgent', $e->refresh()->priority);
        $this->assertTrue($e->history()->where('event', 'like', '%PRIORITY%')->exists());
    }

    public function test_unknown_priority_is_rejected(): void
    {
        $w = Q::world();
        $this->expectException(BookingException::class);
        $this->token($w, '09:00:00', null, 'vip');
    }

    // ---- walk-ins -------------------------------------------------------------------------------------------------------

    public function test_registered_walk_in_gets_a_real_appointment_checked_in_with_a_token(): void
    {
        $w = Q::world();
        $r = $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id, 'visit_reason' => 'Fever']);
        $this->assertTrue($r['booked']);
        $this->assertSame('CHECKED_IN', $r['appointment']->status);
        $this->assertSame($r['appointment']->id, $r['entry']->appointment_id);
        $this->assertSame(1, $r['entry']->number());
        $this->assertSame(1, Appointment::query()->where('patient_id', $w['patient']->id)->count());
    }

    public function test_walk_in_never_double_books_an_occupied_slot(): void
    {
        $w = Q::world();
        Q::appt($w, Fixtures::patient(), '09:00:00');
        $d = ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id];
        try {
            $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d + ['slot_time' => '09:00']);
            $this->fail('an occupied slot must be refused');
        } catch (BookingException $e) {
            $this->assertSame(BookingException::CONFLICT, $e->status);
        }
        $r = $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d);   // no slot named: the next free one is used
        $this->assertNotSame('09:00:00', $r['appointment']->appointment_time);
        $this->assertSame(1, Appointment::query()->where('doctor_id', $w['doctor']->id)->where('appointment_time', '09:00:00')->whereDate('appointment_date', Q::TODAY)->count());
    }

    public function test_walk_in_without_any_free_slot_is_refused_or_explicitly_unbooked(): void
    {
        $w = Q::world();
        $this->travelTo(Q::now('13:00'));                      // the 09:00-12:00 window is over: no slot can exist
        $d = ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id];
        try {
            $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d);
            $this->fail('expected WalkInNoSlotException');
        } catch (WalkInNoSlotException $e) {
            $this->assertSame(0, OpdQueueEntry::query()->count(), 'a refused walk-in leaves nothing behind');
            $this->assertSame(0, Appointment::query()->count());
        }
        $r = $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d + ['allow_unbooked' => true]);
        $this->assertFalse($r['booked']);
        $this->assertNull($r['entry']->appointment_id);
        $this->assertSame('Waiting', $r['entry']->status);
    }

    public function test_unbooked_walk_in_cannot_start_a_consultation_or_be_invoiced(): void
    {
        $w = Q::world();
        $this->travelTo(Q::now('13:00'));
        $r = $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id, 'allow_unbooked' => true]);
        $this->queue->callNext($w['doctor'], $w['clinic']->id, $w['doctor']->user);
        $this->expectException(BookingException::class);
        $this->queue->transition($r['entry']->refresh(), 'In Consultation', $w['doctor']->user);
    }

    public function test_unregistered_visitor_is_always_unbooked_and_a_shared_phone_needs_confirmation(): void
    {
        $w = Q::world();
        $phone = \App\Models\User::find($w['patient']->user_id)->phone ?: '9000000001';
        \App\Models\User::whereKey($w['patient']->user_id)->update(['phone' => $phone]);
        $base = ['doctor_id' => $w['doctor']->id, 'walk_in_name' => 'Fictional Visitor', 'walk_in_phone' => $phone];
        try {
            $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $base);
            $this->fail('a registered patient already uses this phone');
        } catch (BookingException $x) {
            $this->assertSame(0, OpdQueueEntry::query()->count());
        }
        $r = $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $base + ['confirm_new_person' => true]);
        $this->assertFalse($r['booked']);
        $this->assertNull($r['entry']->appointment_id);
        $this->assertSame('Fictional Visitor', $r['entry']->displayName());
    }

    public function test_walk_in_needs_a_name_when_no_patient_is_chosen(): void
    {
        $w = Q::world();
        $this->expectException(BookingException::class);
        $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, ['doctor_id' => $w['doctor']->id, 'walk_in_name' => ' ']);
    }

    public function test_a_second_active_token_for_the_same_walk_in_patient_and_doctor_is_refused(): void
    {
        $w = Q::world();
        $d = ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id];
        $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d);
        $this->expectException(BookingException::class);
        $this->queue->registerWalkIn($w['rec']->user, $w['rec'], $w['clinic']->id, $d);
    }

    public function test_a_receptionist_outside_the_clinic_or_scope_cannot_register_for_that_doctor(): void
    {
        $w = Q::world();
        $other = Fixtures::receptionist(Fixtures::clinic());
        $this->expectException(BookingException::class);
        $this->queue->registerWalkIn($other->user, $other, $other->clinic_id, ['patient_id' => $w['patient']->id, 'doctor_id' => $w['doctor']->id]);
    }

    public function test_database_refuses_a_duplicate_token_number_or_a_second_active_entry(): void
    {
        $w = Q::world();
        $e = $this->token($w);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('opd_queue')->insert(['clinic_id' => $e->clinic_id, 'doctor_id' => $e->doctor_id, 'queue_date' => Q::TODAY, 'token_number' => $e->number(), 'patient_id' => null, 'status' => 'Waiting']);
    }
}
