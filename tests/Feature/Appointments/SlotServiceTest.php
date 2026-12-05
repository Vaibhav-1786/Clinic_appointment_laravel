<?php

namespace Tests\Feature\Appointments;

use App\Models\Appointment;
use App\Models\ClinicHoliday;
use App\Models\DoctorBreak;
use App\Models\DoctorLeave;
use App\Services\Appointments\SlotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class SlotServiceTest extends TestCase
{
    use RefreshDatabase;

    private const MON = '2030-01-14';   // a Monday
    private const TUE = '2030-01-15';

    private SlotService $slots;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
        $this->slots = app(SlotService::class);
    }

    private function labels(array $slots, bool $onlyAvailable = false): array
    {
        $rows = $onlyAvailable ? array_filter($slots, fn ($s) => $s['available']) : $slots;

        return array_values(array_map(fn ($s) => $s['label'], $rows));
    }

    public function test_generates_slots_from_the_weekly_window_using_the_doctors_duration(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();

        $slots = $this->slots->slots($doctor->id, $clinic->id, self::MON);

        $this->assertCount(12, $slots);                       // 09:00-12:00 / 15 min
        $this->assertSame('09:00', $slots[0]['label']);
        $this->assertSame('09:15:00', $slots[0]['end']);
        $this->assertSame('11:45', $slots[11]['label']);
        $this->assertTrue($slots[0]['available']);

        Fixtures::duration($doctor, 30);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'], $this->labels($this->slots->slots($doctor->id, $clinic->id, self::MON)));
    }

    public function test_day_of_week_zero_is_monday_and_other_days_are_empty(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();

        $this->assertNotEmpty($this->slots->slots($doctor->id, $clinic->id, self::MON));
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::TUE));
    }

    public function test_a_slot_that_would_not_fit_in_the_window_is_not_generated(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        Fixtures::duration($doctor, 50);                      // 180 / 50 -> only 3 fit

        $this->assertCount(3, $this->slots->slots($doctor->id, $clinic->id, self::MON));
    }

    public function test_two_windows_are_shifts_and_the_gap_between_them_is_a_break(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::duration($doctor, 30);
        Fixtures::window($doctor, $clinic, 0, '09:00:00', '10:00:00');
        Fixtures::window($doctor, $clinic, 0, '14:00:00', '15:00:00');

        $this->assertSame(['09:00', '09:30', '14:00', '14:30'], $this->labels($this->slots->slots($doctor->id, $clinic->id, self::MON)));
    }

    public function test_explicit_breaks_remove_every_overlapping_slot(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        DoctorBreak::create(['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '10:00:00', 'end_time' => '10:30:00', 'label' => 'Tea']);

        $labels = $this->labels($this->slots->slots($doctor->id, $clinic->id, self::MON));

        $this->assertNotContains('10:00', $labels);
        $this->assertNotContains('10:15', $labels);
        $this->assertContains('09:45', $labels);
        $this->assertContains('10:30', $labels);
        $this->assertCount(10, $labels);
    }

    public function test_a_break_that_clips_a_slot_removes_that_slot(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        DoctorBreak::create(['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'day_of_week' => 0, 'start_time' => '10:05:00', 'end_time' => '10:10:00']);

        $labels = $this->labels($this->slots->slots($doctor->id, $clinic->id, self::MON));
        $this->assertNotContains('10:00', $labels);           // 10:00-10:15 contains the break
        $this->assertContains('10:15', $labels);
    }

    public function test_doctor_leave_and_clinic_holiday_close_the_day(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();

        DoctorLeave::create(['doctor_id' => $doctor->id, 'leave_date' => self::MON, 'reason' => 'x']);
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::MON));

        DoctorLeave::where('doctor_id', $doctor->id)->delete();
        $this->assertNotEmpty($this->slots->slots($doctor->id, $clinic->id, self::MON));

        ClinicHoliday::create(['clinic_id' => $clinic->id, 'holiday_date' => self::MON, 'reason' => 'x']);
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::MON));
    }

    public function test_past_dates_have_no_slots_and_started_slots_today_are_unavailable(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, '2030-01-07'));

        $this->travelTo(CarbonImmutable::parse('2030-01-14 10:20:00', 'Asia/Kolkata'));
        $slots = $this->slots->slots($doctor->id, $clinic->id, self::MON);
        $byLabel = array_column($slots, null, 'label');

        $this->assertFalse($byLabel['10:15']['available']);
        $this->assertSame('past', $byLabel['10:15']['reason']);
        $this->assertTrue($byLabel['10:30']['available']);
    }

    public function test_malformed_and_unparseable_dates_return_nothing(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        foreach (['', 'garbage', '2030-13-01', '2030-02-30', '14/01/2030', '2030-1-4'] as $bad) {
            $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, $bad), "date [$bad]");
        }
    }

    public function test_a_booked_slot_is_unavailable_but_cancelled_and_no_show_slots_are_free_again(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');
        $byLabel = fn () => array_column($this->slots->slots($doctor->id, $clinic->id, self::MON), null, 'label');

        $this->assertFalse($byLabel()['10:00']['available']);
        $this->assertSame('booked', $byLabel()['10:00']['reason']);
        $this->assertTrue($byLabel()['10:15']['available']);

        foreach (['CANCELLED', 'NO_SHOW'] as $status) {
            $a->forceFill(['status' => $status])->save();
            $this->assertTrue($byLabel()['10:00']['available'], "$status must free the slot");
            $a->forceFill(['status' => 'CONFIRMED'])->save();
        }

        foreach (['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'] as $status) {
            $a->forceFill(['status' => $status])->save();
            $this->assertFalse($byLabel()['10:00']['available'], "$status keeps the slot");
        }
    }

    public function test_a_booking_at_another_clinic_blocks_the_doctor_everywhere(): void
    {
        [$clinicA, $doctor, $patient] = Fixtures::bookable();
        $clinicB = Fixtures::clinic();
        \App\Models\ClinicDoctor::create(['clinic_id' => $clinicB->id, 'doctor_id' => $doctor->id]);
        Fixtures::window($doctor, $clinicB, 0, '09:00:00', '12:00:00');
        Fixtures::appointment($patient, $doctor, $clinicA, self::MON, '10:00:00');

        $slot = array_column($this->slots->slots($doctor->id, $clinicB->id, self::MON), null, 'label')['10:00'];

        $this->assertFalse($slot['available']);
    }

    public function test_interval_overlap_blocks_a_partially_overlapping_slot(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');
        $a->forceFill(['end_time' => '10:30:00'])->save();           // booked as a 30-minute visit

        $byLabel = array_column($this->slots->slots($doctor->id, $clinic->id, self::MON), null, 'label');

        $this->assertFalse($byLabel['10:00']['available']);
        $this->assertFalse($byLabel['10:15']['available'], '10:15-10:30 overlaps 10:00-10:30');
        $this->assertTrue($byLabel['10:30']['available'], 'back-to-back (existing_end == new_start) is allowed');
        $this->assertTrue($byLabel['09:45']['available'], 'back-to-back (new_end == existing_start) is allowed');
    }

    public function test_legacy_rows_without_end_time_use_the_doctors_current_duration(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::appointment($patient, $doctor, $clinic, self::MON, '10:00:00');   // no end_time (legacy shape)
        Fixtures::duration($doctor, 30);

        $byLabel = array_column($this->slots->slots($doctor->id, $clinic->id, self::MON), null, 'label');

        $this->assertFalse($byLabel['10:00']['available']);
        $this->assertTrue($byLabel['10:30']['available']);
    }

    public function test_inactive_windows_inactive_clinic_links_and_broken_rows_are_ignored(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::window($doctor, $clinic, 0, '09:00:00', '10:00:00', ['is_active' => 0]);
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::MON));

        Fixtures::window($doctor, $clinic, 0, '11:00:00', '10:00:00');      // end before start
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::MON));

        Fixtures::window($doctor, $clinic, 0, '09:00:00', '10:00:00');
        $this->assertNotEmpty($this->slots->slots($doctor->id, $clinic->id, self::MON));
        \App\Models\ClinicDoctor::where('doctor_id', $doctor->id)->update(['status' => 'inactive']);
        $this->assertSame([], $this->slots->slots($doctor->id, $clinic->id, self::MON));
    }

    public function test_overlapping_windows_never_produce_duplicate_slots(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::window($doctor, $clinic, 0, '09:00:00', '10:00:00');
        Fixtures::window($doctor, $clinic, 0, '09:30:00', '10:30:00');

        $labels = $this->labels($this->slots->slots($doctor->id, $clinic->id, self::MON));
        $this->assertSame($labels, array_values(array_unique($labels)));
    }

    public function test_find_matches_only_exact_slot_starts(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();

        $this->assertNotNull($this->slots->find($doctor->id, $clinic->id, self::MON, '10:15'));
        $this->assertNotNull($this->slots->find($doctor->id, $clinic->id, self::MON, '10:15:00'));
        $this->assertNull($this->slots->find($doctor->id, $clinic->id, self::MON, '10:10'));
        $this->assertNull($this->slots->find($doctor->id, $clinic->id, self::MON, '25:00'));
        $this->assertNull($this->slots->find($doctor->id, $clinic->id, self::MON, 'abc'));
    }
}
