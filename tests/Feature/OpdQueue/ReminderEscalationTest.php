<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationUserSetting;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Reminders\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class ReminderEscalationTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private ReminderService $rem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Q::now('04:00'));
        $this->rem = app(ReminderService::class);
    }

    /** An appointment with an UPCOMING reminder that was really sent two hours ago and was never confirmed. */
    private function sentReminder(array $w, string $time = '09:00:00'): array
    {
        $a = Q::appt($w, null, $time);
        [$r] = $this->rem->claim($a, 'UPCOMING');
        $r->forceFill(['status' => 'SENT', 'sent_at' => now()->subHours(2)])->save();

        return [$a, $r];
    }

    public function test_a_reminder_row_is_unique_per_appointment_kind_and_cycle(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        [$r1, $c1] = $this->rem->claim($a, 'UPCOMING');
        [$r2, $c2] = $this->rem->claim($a, 'UPCOMING');
        $this->assertTrue($c1);
        $this->assertFalse($c2);
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame(1, AppointmentReminder::query()->where('appointment_id', $a->id)->count());
    }

    public function test_the_database_itself_refuses_a_duplicate_reminder(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        $this->rem->claim($a, 'UPCOMING');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('appointment_reminders')->insert(['appointment_id' => $a->id, 'clinic_id' => $a->clinic_id, 'patient_id' => $a->patient_id, 'kind' => 'UPCOMING', 'cycle' => 1, 'status' => 'PENDING']);
    }

    public function test_a_rescheduled_appointment_starts_a_new_reminder_cycle(): void
    {
        $w = Q::world();
        $a = Q::appt($w);
        $this->rem->claim($a, 'UPCOMING');
        $this->assertSame(1, $this->rem->cycle($a));
        DB::table('appointment_status_history')->insert(['appointment_id' => $a->id, 'event' => 'RESCHEDULED', 'created_at' => now()]);
        $this->assertSame(2, $this->rem->cycle($a));
        [, $created] = $this->rem->claim($a, 'UPCOMING');
        $this->assertTrue($created, 'the moved appointment must be reminded again');
    }

    public function test_the_reminder_command_sends_once_per_appointment_however_often_it_runs(): void
    {
        $w = Q::world();
        $a = Q::appt($w, null, '10:00:00');
        Artisan::call('appointments:send-reminders');
        Artisan::call('appointments:send-reminders');
        $this->assertSame(1, AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'UPCOMING')->count());
        $this->assertSame(1, Notification::query()->where('user_id', $w['patient']->user_id)->where('type', 'appointment_reminder')->count());
        $this->assertSame(1, NotificationDelivery::query()->where('user_id', $w['patient']->user_id)->where('type', 'appointment_reminder')->where('channel', 'email')->count());
    }

    public function test_a_patient_chosen_lead_time_is_respected(): void
    {
        $w = Q::world();
        $a = Q::appt($w, null, '10:00:00');                                     // 6 hours away
        $s = new NotificationUserSetting;
        $s->forceFill(['user_id' => $w['patient']->user_id, 'email_enabled' => 1, 'reminder_lead_hours' => 2])->save();
        Artisan::call('appointments:send-reminders');
        $this->assertSame(0, AppointmentReminder::query()->where('appointment_id', $a->id)->count(), 'this patient asked for 2 hours notice');
        $this->travelTo(Q::now('08:30'));
        Artisan::call('appointments:send-reminders');
        $this->assertSame(1, AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'UPCOMING')->count());
    }

    public function test_an_unconfirmed_reminder_is_escalated_once_and_staff_get_a_task(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w);
        $first = $this->rem->escalateDue();
        $second = $this->rem->escalateDue();
        $this->assertSame(1, $first['escalated']);
        $this->assertSame(0, $second['escalated'], 'idempotent');
        $esc = AppointmentReminder::query()->where('appointment_id', $a->id)->where('kind', 'ESCALATION')->firstOrFail();
        $this->assertSame('OPEN', $esc->task_status);
        $this->assertSame(1, Notification::query()->where('user_id', $w['patient']->user_id)->where('type', 'appointment_escalation')->count());
        $this->assertSame(1, Notification::query()->where('user_id', $w['rec']->user_id)->where('category', 'reminder')->count());
    }

    public function test_no_escalation_when_confirmed_or_when_nothing_was_sent_or_still_too_early(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w, '09:00:00');
        $this->rem->acknowledge($a, $w['patient']->user);
        $this->assertSame(0, $this->rem->escalateDue()['escalated']);

        $w2 = Q::world();
        Q::appt($w2, null, '09:00:00');                                          // no reminder was ever sent
        $this->assertSame(0, $this->rem->escalateDue()['escalated']);

        $w3 = Q::world();
        $this->sentReminder($w3, '11:45:00');                                     // 7h45m away, normal risk: not yet
        $this->assertSame(0, $this->rem->escalateDue()['escalated']);
    }

    public function test_a_recent_reminder_gets_time_to_be_read_before_escalation(): void
    {
        $w = Q::world();
        [, $r] = $this->sentReminder($w);
        $r->forceFill(['sent_at' => now()->subMinutes(10)])->save();
        $this->assertSame(0, $this->rem->escalateDue()['escalated']);
    }

    public function test_patient_confirmation_resolves_the_open_task(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w);
        $this->rem->escalateDue();
        $this->asPatient($w['patient'])->post(route('patient.appointments.acknowledge', $a))->assertRedirect();
        $esc = AppointmentReminder::query()->where('kind', 'ESCALATION')->first();
        $this->assertSame('RESOLVED', $esc->task_status);
        $this->assertNotNull($esc->acknowledged_at);
    }

    public function test_only_an_upcoming_confirmed_appointment_can_be_confirmed_and_only_by_its_owner(): void
    {
        $w = Q::world();
        $done = Q::appt($w, null, '09:00:00', Q::TODAY, 'CANCELLED');
        try {
            $this->rem->acknowledge($done, $w['patient']->user);
            $this->fail('a cancelled appointment cannot be confirmed');
        } catch (BookingException $e) {
            $this->assertSame(BookingException::CONFLICT, $e->status);
        }
        $a = Q::appt($w, null, '10:00:00');
        $other = Fixtures::patient();
        $this->asPatient($other)->post(route('patient.appointments.acknowledge', $a))->assertStatus(403);
        $this->assertSame(0, AppointmentReminder::query()->where('appointment_id', $a->id)->whereNotNull('acknowledged_at')->count());
    }

    public function test_open_tasks_are_closed_when_the_appointment_is_no_longer_waiting(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w);
        $this->rem->escalateDue();
        app(BookingService::class)->cancel($a->refresh(), $w['rec']->user, 'reception', 'Patient called');
        $this->assertSame(1, $this->rem->closeFinished());
        $this->assertSame('RESOLVED', AppointmentReminder::query()->where('kind', 'ESCALATION')->value('task_status'));
    }

    public function test_reception_can_mark_a_task_called_then_resolved_and_not_reopen_it(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w);
        $this->rem->escalateDue();
        $esc = AppointmentReminder::query()->where('kind', 'ESCALATION')->first();
        $this->asReceptionist($w['rec'])->post(route('receptionist.reminders.task', $esc), ['status' => 'CALLED', 'note' => 'No answer, will retry'])->assertRedirect();
        $this->assertSame('CALLED', $esc->refresh()->task_status);
        $this->asReceptionist($w['rec'])->post(route('receptionist.reminders.task', $esc), ['status' => 'RESOLVED'])->assertRedirect();
        $this->assertSame($w['rec']->user_id, (int) $esc->refresh()->resolved_by_user_id);
        $this->asReceptionist($w['rec'])->post(route('receptionist.reminders.task', $esc), ['status' => 'CALLED'])->assertSessionHas('error');
        $this->assertSame('RESOLVED', $esc->refresh()->task_status);
    }

    public function test_task_actions_are_limited_to_the_clinic_and_to_receptionists(): void
    {
        $w = Q::world();
        [$a] = $this->sentReminder($w);
        $this->rem->escalateDue();
        $esc = AppointmentReminder::query()->where('kind', 'ESCALATION')->first();
        $w2 = Q::world();
        $this->asReceptionist($w2['rec'])->post(route('receptionist.reminders.task', $esc), ['status' => 'RESOLVED'])->assertStatus(403);
        $this->asPatient($w['patient'])->post(route('receptionist.reminders.task', $esc), ['status' => 'RESOLVED'])->assertStatus(403);
        $this->assertSame('OPEN', $esc->refresh()->task_status);
        $this->asReceptionist($w2['rec'])->get(route('receptionist.reminders.index'))->assertOk()->assertDontSee($w['patient']->full_name);
    }

    public function test_reminder_screen_lists_tasks_and_explains_the_delivery_wording(): void
    {
        $w = Q::world();
        $this->sentReminder($w);
        $this->rem->escalateDue();
        $this->asReceptionist($w['rec'])->get(route('receptionist.reminders.index'))->assertOk()->assertSee($w['patient']->full_name)->assertSee('does not prove the patient received', false);
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.reminders.index'))->assertOk();
    }
}
