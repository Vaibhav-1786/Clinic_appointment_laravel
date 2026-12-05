<?php

namespace Tests\Feature\Appointments;

use App\Models\ClinicDoctor;
use App\Models\ClinicHoliday;
use App\Models\DoctorAvailability;
use App\Models\DoctorBreak;
use App\Models\DoctorLeave;
use App\Services\Appointments\SlotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ScheduleManagementTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private const MON = '2030-01-14';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
    }

    public function test_doctor_adds_working_hours_and_patients_can_then_see_slots(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::duration($doctor, 30);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.schedule.windows.store'), ['clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '09:00', 'end_time' => '11:00'])->assertSessionHas('status');

        $slots = app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30'], array_column($slots, 'label'));
        $this->assertDatabaseHas('audit_logs', ['user_id' => $doctor->user_id, 'action' => 'DOCTOR_AVAILABILITY_ADDED']);
        $this->asDoctor($doctor, $clinic)->get(route('doctor.schedule.show'))->assertOk()->assertSee('Monday')->assertSee('09:00');
    }

    public function test_window_validation_rules(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $url = route('doctor.schedule.windows.store');
        $ok = ['clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '09:00', 'end_time' => '11:00'];

        $this->asDoctor($doctor, $clinic)->post($url, [])->assertSessionHasErrors(['day_of_week', 'start_time', 'end_time'], null, 'window');
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'end_time' => '08:00'])->assertSessionHasErrors('end_time', null, 'window');
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'end_time' => '09:00'])->assertSessionHasErrors('end_time', null, 'window');
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'day_of_week' => 7])->assertSessionHasErrors('day_of_week', null, 'window');
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'start_time' => '9am'])->assertSessionHasErrors('start_time', null, 'window');
        $this->assertSame(0, DoctorAvailability::count());

        $this->asDoctor($doctor, $clinic)->post($url, $ok)->assertSessionHas('status');
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'start_time' => '10:00', 'end_time' => '12:00'])->assertSessionHasErrors('start_time', null, 'window');   // overlaps
        $this->asDoctor($doctor, $clinic)->post($url, [...$ok, 'start_time' => '11:00', 'end_time' => '13:00'])->assertSessionHas('status');                            // adjacent is fine
        $this->assertSame(2, DoctorAvailability::count());
    }

    public function test_a_doctor_cannot_edit_a_clinic_they_do_not_belong_to_or_another_doctors_schedule(): void
    {
        $clinic = Fixtures::clinic();
        $other = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $colleague = Fixtures::doctor($clinic);
        $theirs = Fixtures::window($colleague, $clinic, 0, '09:00:00', '10:00:00');
        $theirBreak = DoctorBreak::create(['doctor_id' => $colleague->id, 'clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '09:10:00', 'end_time' => '09:20:00']);
        $theirLeave = DoctorLeave::create(['doctor_id' => $colleague->id, 'leave_date' => '2030-02-01']);

        $this->asDoctor($doctor, $clinic)->post(route('doctor.schedule.windows.store'), ['clinic_id' => $other->id, 'day_of_week' => 0, 'start_time' => '09:00', 'end_time' => '10:00'])->assertForbidden();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.windows.destroy', $theirs))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.breaks.destroy', $theirBreak))->assertForbidden();
        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.leaves.destroy', $theirLeave))->assertForbidden();
        ClinicDoctor::where('doctor_id', $doctor->id)->update(['status' => 'inactive']);
        // membership removed: the account-active middleware ends the session before the controller is reached
        $this->asDoctor($doctor, $clinic)->post(route('doctor.schedule.windows.store'), ['clinic_id' => $clinic->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00'])->assertRedirectContains('/login');
        $this->assertSame(1, DoctorAvailability::count());
        $this->assertSame(1, DoctorBreak::count());
        $this->assertSame(1, DoctorLeave::count());
    }

    public function test_removing_a_window_removes_the_slots_but_never_touches_existing_appointments(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $appt = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');
        $window = DoctorAvailability::firstOrFail();

        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.windows.destroy', $window))->assertSessionHas('status');

        $this->assertSame([], app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON));
        $this->assertSame('CONFIRMED', $appt->refresh()->status);
    }

    public function test_breaks_must_sit_inside_a_working_window_and_block_slots(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $url = route('doctor.schedule.breaks.store');

        $this->asDoctor($doctor, $clinic)->post($url, ['clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '12:00', 'end_time' => '13:00'])->assertSessionHasErrors('start_time', null, 'break');
        $this->asDoctor($doctor, $clinic)->post($url, ['clinic_id' => $clinic->id, 'day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '10:30'])->assertSessionHasErrors('start_time', null, 'break');
        $this->asDoctor($doctor, $clinic)->post($url, ['clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '10:30', 'end_time' => '10:00'])->assertSessionHasErrors('end_time', null, 'break');

        $this->asDoctor($doctor, $clinic)->post($url, ['clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '10:30', 'label' => 'Tea'])->assertSessionHas('status');
        $this->assertNotContains('10:15', array_column(app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON), 'label'));

        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.breaks.destroy', DoctorBreak::firstOrFail()))->assertSessionHas('status');
        $this->assertContains('10:15', array_column(app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON), 'label'));
    }

    public function test_leave_over_a_date_range_creates_one_row_per_day_and_blocks_booking(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');

        $this->asDoctor($doctor, $clinic)->post(route('doctor.schedule.leaves.store'), ['from_date' => self::MON, 'to_date' => '2030-01-16', 'reason' => 'Conference'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '3 day(s)') && str_contains($m, '1 existing appointment'));

        $this->assertSame(3, DoctorLeave::count());
        $this->assertSame([], app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON));
        // overlapping range does not duplicate days
        $this->asDoctor($doctor, $clinic)->post(route('doctor.schedule.leaves.store'), ['from_date' => '2030-01-16', 'to_date' => '2030-01-17'])->assertSessionHas('status');
        $this->assertSame(4, DoctorLeave::count());

        $this->asDoctor($doctor, $clinic)->delete(route('doctor.schedule.leaves.destroy', DoctorLeave::whereDate('leave_date', self::MON)->first()))->assertSessionHas('status');
        $this->assertNotEmpty(app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON));
    }

    public function test_leave_validation(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $url = route('doctor.schedule.leaves.store');

        $this->asDoctor($doctor, $clinic)->post($url, [])->assertSessionHasErrors(['from_date', 'to_date'], null, 'leave');
        $this->asDoctor($doctor, $clinic)->post($url, ['from_date' => '2030-01-20', 'to_date' => '2030-01-19'])->assertSessionHasErrors('to_date', null, 'leave');
        $this->asDoctor($doctor, $clinic)->post($url, ['from_date' => '2030-01-10', 'to_date' => '2030-01-12'])->assertSessionHasErrors('from_date', null, 'leave');   // past
        $this->asDoctor($doctor, $clinic)->post($url, ['from_date' => '2030-02-01', 'to_date' => '2030-06-01'])->assertSessionHasErrors('to_date', null, 'leave');        // too long
        $this->asDoctor($doctor, $clinic)->post($url, ['from_date' => 'x', 'to_date' => 'y'])->assertSessionHasErrors(['from_date', 'to_date'], null, 'leave');
        $this->assertSame(0, DoctorLeave::count());
    }

    public function test_changing_slot_length_validates_and_never_creates_overlaps_with_existing_bookings(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $this->asDoctor($doctor, $clinic)->put(route('doctor.schedule.duration'), ['duration' => 7])->assertSessionHasErrors('duration');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.schedule.duration'), ['duration' => 'abc'])->assertSessionHasErrors('duration');

        // book a 15-minute visit at 10:00, then switch to 30-minute slots: the 10:00-10:15 booking must still block 10:00 only
        $svc = app(\App\Services\Appointments\BookingService::class);
        $rec = Fixtures::receptionist($clinic);
        $a = $svc->approveRequest($svc->createRequest($patient, $patient->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => self::MON, 'requested_time' => '10:00']), $rec->user, $rec->id);

        $this->asDoctor($doctor, $clinic)->put(route('doctor.schedule.duration'), ['duration' => 30])->assertSessionHas('status');
        $this->assertSame(30, $doctor->refresh()->appointment_duration_minutes);
        $this->assertSame('10:15:00', $a->refresh()->end_time, 'existing appointments keep their own length');
        $byLabel = array_column(app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON), null, 'label');
        $this->assertFalse($byLabel['10:00']['available']);
        $this->assertTrue($byLabel['10:30']['available']);
    }

    // ------------------------------------------------------------------ clinic holidays

    public function test_receptionist_manages_clinic_holidays_and_they_block_booking(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');

        $this->asReceptionist($rec)->post(route('receptionist.holidays.store'), ['holiday_date' => self::MON, 'reason' => 'Festival'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 existing appointment'));
        $this->assertSame([], app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON));
        $this->asReceptionist($rec)->get(route('receptionist.holidays.index'))->assertOk()->assertSee('Festival');

        $this->asReceptionist($rec)->post(route('receptionist.holidays.store'), ['holiday_date' => self::MON])->assertSessionHasErrors('holiday_date');   // duplicate
        $this->asReceptionist($rec)->post(route('receptionist.holidays.store'), ['holiday_date' => '2030-01-01'])->assertSessionHasErrors('holiday_date');   // past
        $this->asReceptionist($rec)->post(route('receptionist.holidays.store'), ['holiday_date' => 'bad'])->assertSessionHasErrors('holiday_date');

        $this->asReceptionist($rec)->delete(route('receptionist.holidays.destroy', ClinicHoliday::firstOrFail()))->assertSessionHas('status');
        $this->assertNotEmpty(app(SlotService::class)->slots($doctor->id, $clinic->id, self::MON));
    }

    public function test_a_receptionist_cannot_delete_another_clinics_holiday(): void
    {
        $a = Fixtures::clinic();
        $b = Fixtures::clinic();
        $h = ClinicHoliday::create(['clinic_id' => $a->id, 'holiday_date' => '2030-03-01']);

        $this->asReceptionist(Fixtures::receptionist($b))->delete(route('receptionist.holidays.destroy', $h))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($b))->get(route('receptionist.holidays.index'))->assertDontSee('2030');
        $this->assertSame(1, ClinicHoliday::count());
        $this->asPatient(Fixtures::patient())->get(route('receptionist.holidays.index'))->assertForbidden();
    }
}
