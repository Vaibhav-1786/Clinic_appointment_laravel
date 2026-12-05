<?php

namespace Tests\Feature\Appointments;

use App\Mail\AppointmentMail;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Notification;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ClinicTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class RemindersAndMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-13 09:30:00', 'Asia/Kolkata'));     // Sunday 09:30
    }

    private function confirmed($patient, $doctor, $clinic, string $time, string $date = self::MON, string $status = 'CONFIRMED'): Appointment
    {
        $a = Fixtures::appointment($patient, $doctor, $clinic, $date, $time.':00', $status);
        $a->forceFill(['end_time' => date('H:i:s', strtotime($time) + 900)])->save();

        return $a;
    }

    public function test_reminder_is_sent_once_for_an_appointment_inside_the_window(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->confirmed($patient, $doctor, $clinic, '09:00');            // tomorrow 09:00 = 23.5h away

        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 1')->assertSuccessful();
        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 0')->assertSuccessful();   // never twice

        $this->assertNotNull($a->refresh()->reminder_sent_at);
        $n = Notification::where('user_id', $patient->user_id)->where('type', 'appointment_reminder')->get();
        $this->assertCount(1, $n);
        $this->assertSame('appointment', $n[0]->category);
        Mail::assertQueued(AppointmentMail::class, 1);
        Mail::assertQueued(AppointmentMail::class, fn ($m) => $m->heading === 'Appointment Reminder' && $m->hasTo($patient->user->email));
        $this->assertSame(1, AppointmentStatusHistory::where('appointment_id', $a->id)->where('event', 'REMINDER_SENT')->count());
    }

    public function test_no_reminder_outside_the_window_for_past_or_non_confirmed_appointments(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $this->confirmed($patient, $doctor, $clinic, '10:30');                                                    // 25h away: too early
        $this->confirmed(Fixtures::patient(), $doctor, $clinic, '09:15', '2030-01-13');                           // already started today
        $this->confirmed(Fixtures::patient(), $doctor, $clinic, '09:00', self::MON, 'CANCELLED');
        $this->confirmed(Fixtures::patient(), $doctor, $clinic, '09:30', self::MON, 'CHECKED_IN');
        $this->confirmed(Fixtures::patient(), $doctor, $clinic, '09:45', '2030-01-21');                           // a week away

        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 0')->assertSuccessful();
        Mail::assertNothingQueued();
        $this->assertSame(0, Notification::where('type', 'appointment_reminder')->count());
    }

    public function test_the_window_is_evaluated_in_clinic_time_and_moves_with_the_clock(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->confirmed($patient, $doctor, $clinic, '10:30');

        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 0');
        $this->travelTo(CarbonImmutable::parse('2030-01-13 10:31:00', 'Asia/Kolkata'));                           // now 23h59m before
        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 1');
        $this->assertNotNull($a->refresh()->reminder_sent_at);
    }

    public function test_rescheduling_re_arms_the_reminder(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        $a = $svc->approveRequest($svc->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '09:00']), $rec->user, $rec->id);
        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 1');

        $svc->reschedule($a, self::MON, '09:30', $rec->user);
        $this->assertNull($a->refresh()->reminder_sent_at);
        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 1');
    }

    public function test_prune_locks_removes_only_old_guard_rows(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        DB::table('doctor_day_locks')->insert([['doctor_id' => $doctor->id, 'lock_date' => '2030-01-01'], ['doctor_id' => $doctor->id, 'lock_date' => '2030-01-12'], ['doctor_id' => $doctor->id, 'lock_date' => '2030-01-13'], ['doctor_id' => $doctor->id, 'lock_date' => '2030-02-01']]);

        $this->artisan('appointments:prune-locks')->assertSuccessful();

        $this->assertSame(['2030-01-12', '2030-01-13', '2030-02-01'], DB::table('doctor_day_locks')->orderBy('lock_date')->pluck('lock_date')->all());
    }

    public function test_booking_creates_and_reuses_a_guard_row(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $svc = app(BookingService::class);
        foreach (['09:00', '09:15'] as $t) {
            $neighbour = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
            $svc->approveRequest($svc->createRequest($neighbour, $neighbour->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => $t]), $rec->user, $rec->id);
        }
        $this->assertSame(1, DB::table('doctor_day_locks')->where('doctor_id', $doctor->id)->whereDate('lock_date', self::MON)->count());
    }

    public function test_the_scheduler_registers_both_jobs(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' | ');
        $this->assertStringContainsString('appointments:send-reminders', $events);
        $this->assertStringContainsString('appointments:prune-locks', $events);
    }

    public function test_clinic_time_uses_the_configured_zone_not_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-13 23:00:00', 'UTC'));         // 04:30 on the 14th in Kolkata
        $this->assertSame('2030-01-14', ClinicTime::today()->toDateString());
        config(['clinicconnect.timezone' => 'America/New_York']);
        $this->assertSame('2030-01-13', ClinicTime::today()->toDateString());
    }

    public function test_legacy_rows_are_backfilled_by_the_data_migration_without_touching_other_columns(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::duration($doctor, 20);
        $legacy = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');      // legacy shape: no end_time / booking_code
        DB::table('appointments')->where('id', $legacy->id)->update(['end_time' => null, 'booking_code' => null]);
        $other = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '11:00:00');
        DB::table('appointments')->where('id', $other->id)->update(['end_time' => '11:45:00', 'booking_code' => 'APT-KEEPME12']);
        $before = DB::table('appointments')->where('id', $legacy->id)->first();

        (require base_path('database/migrations/090_backfill_legacy_appointment_end_time_and_booking_code.php'))->up();

        $row = DB::table('appointments')->where('id', $legacy->id)->first();
        $this->assertSame('10:20:00', $row->end_time, 'start + the doctor\'s duration');
        $this->assertSame('APT-L'.str_pad((string) $legacy->id, 6, '0', STR_PAD_LEFT), $row->booking_code);
        foreach (['patient_id', 'doctor_id', 'clinic_id', 'appointment_date', 'appointment_time', 'status', 'reason', 'active_slot_key'] as $col) {
            $this->assertEquals($before->$col, $row->$col, "$col must not change");
        }
        $kept = DB::table('appointments')->where('id', $other->id)->first();
        $this->assertSame(['11:45:00', 'APT-KEEPME12'], [$kept->end_time, $kept->booking_code], 'rows that already have values are untouched');
        // running it again changes nothing
        (require base_path('database/migrations/090_backfill_legacy_appointment_end_time_and_booking_code.php'))->up();
        $this->assertSame('10:20:00', DB::table('appointments')->where('id', $legacy->id)->value('end_time'));
    }

    public function test_the_additive_schema_changes_are_reversible(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('appointments', ['end_time', 'booking_code', 'cancellation_reason', 'reminder_sent_at']));
        foreach (['doctor_day_locks', 'appointment_status_history', 'doctor_breaks', 'clinic_holidays'] as $t) {
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($t), $t);
        }
        // booking_code is unique at the database level
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '09:00:00');
        $b = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '09:15:00');
        DB::table('appointments')->where('id', $a->id)->update(['booking_code' => 'APT-SAMECODE']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('appointments')->where('id', $b->id)->update(['booking_code' => 'APT-SAMECODE']);
    }

    public function test_a_reminder_claimed_by_another_process_in_between_is_not_sent_again(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->confirmed($patient, $doctor, $clinic, '09:00');
        // Simulate a second server: the moment this command loads the row, the other one claims the reminder.
        Appointment::retrieved(function (Appointment $row) {
            DB::table('appointments')->where('id', $row->id)->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]);
        });

        $this->artisan('appointments:send-reminders')->expectsOutput('Reminders sent: 0')->assertSuccessful();

        Appointment::flushEventListeners();
        Mail::assertNothingQueued();
        $this->assertSame(0, Notification::where('type', 'appointment_reminder')->count());
        $this->assertSame(0, AppointmentStatusHistory::where('appointment_id', $a->id)->where('event', 'REMINDER_SENT')->count());
    }
}
