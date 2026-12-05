<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Verifies the preserved original rule: uq_active_slot + trigger-maintained active_slot_key. */
class AppointmentSlotTriggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_trigger_sets_active_slot_key_for_active_appointments(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $a = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, '2030-02-01', '09:30:00');

        $this->assertSame("{$doctor->id}-2030-02-01-09:30:00", $a->active_slot_key);
    }

    public function test_identical_active_slot_cannot_be_double_booked(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, '2030-02-01', '09:30:00');

        $this->expectException(QueryException::class);
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, '2030-02-01', '09:30:00');
    }

    public function test_cancelled_slot_can_be_rebooked_and_cancelling_frees_it(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);
        $first = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, '2030-02-01', '09:30:00');

        $first->status = 'CANCELLED';
        $first->save();
        $this->assertNull($first->refresh()->active_slot_key);

        $second = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, '2030-02-01', '09:30:00');
        $this->assertNotNull($second->active_slot_key);
        $this->assertSame(2, DB::table('appointments')->where('doctor_id', $doctor->id)->count());
    }
}
