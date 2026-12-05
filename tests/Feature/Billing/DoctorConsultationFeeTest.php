<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Doctor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Feature 2: a doctor edits their OWN consultation fee (doctors.consultation_fee, the one global fee).
 */
class DoctorConsultationFeeTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function fee(Doctor $d): string
    {
        return (string) Doctor::query()->whereKey($d->id)->value('consultation_fee');
    }

    private function doctorAt500(): array
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic, ['consultation_fee' => '500.00']);

        return [$clinic, $doctor];
    }

    public function test_the_dashboard_shows_the_current_fee_and_a_form_for_it(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()
            ->assertSee('Consultation fee')->assertSee('₹500.00')->assertSee(route('doctor.fee.update'), false)->assertSee('name="consultation_fee"', false);
    }

    public function test_a_doctor_with_no_fee_set_sees_fee_not_available_not_zero(): void
    {
        $clinic = Fixtures::clinic();
        $doctor = Fixtures::doctor($clinic);   // column default 0.00 = not set

        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertSee('Fee not available')->assertDontSee('₹0.00');
    }

    public function test_a_doctor_updates_their_own_fee_from_500_to_800_and_the_dashboard_refreshes_from_the_database(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => '800'])
            ->assertRedirect(route('doctor.dashboard'))->assertSessionHas('status')->assertSessionHasNoErrors();

        $this->assertSame('800.00', $this->fee($doctor));
        $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))->assertOk()->assertSee('₹800.00')->assertDontSee('₹500.00');
    }

    public function test_success_message_is_shown_after_saving(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->followingRedirects()->put(route('doctor.fee.update'), ['consultation_fee' => '650.50'])
            ->assertOk()->assertSee('Consultation fee updated')->assertSee('₹650.50');
        $this->assertSame('650.50', $this->fee($doctor));
    }

    public function test_accepted_boundaries_and_decimal_formats(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();
        foreach (['0' => '0.00', '1000000' => '1000000.00', '1000000.00' => '1000000.00', '800.5' => '800.50', '799.99' => '799.99', ' 800 ' => '800.00'] as $in => $stored) {
            $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => $in])->assertSessionHasNoErrors();
            $this->assertSame($stored, $this->fee($doctor), "input '$in'");
        }
    }

    public function test_invalid_negative_and_excessive_fees_are_rejected_and_nothing_changes(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();
        $bad = ['', 'abc', '-1', '-0.01', '1000000.01', '1000001', '99999999', '10.999', '10.001', '1e3', '1,000', '0x10', '₹500', '5 00', 'NaN', 'INF', '.5', '5.'];

        foreach ($bad as $value) {
            $this->asDoctor($doctor, $clinic)->from(route('doctor.dashboard'))->put(route('doctor.fee.update'), ['consultation_fee' => $value])
                ->assertRedirect(route('doctor.dashboard'))->assertSessionHasErrors('consultation_fee');
            $this->assertSame('500.00', $this->fee($doctor), "value '$value' must not be saved");
        }
        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), [])->assertSessionHasErrors('consultation_fee');
        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => ['800']])->assertSessionHasErrors('consultation_fee');
        $this->assertSame('500.00', $this->fee($doctor));
        $this->assertSame(0, AuditLog::where('action', 'DOCTOR_FEE_UPDATED')->count(), 'rejected input is not a change');
    }

    public function test_the_error_is_shown_on_the_dashboard(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->followingRedirects()->from(route('doctor.dashboard'))->put(route('doctor.fee.update'), ['consultation_fee' => '-5'])
            ->assertOk()->assertSee('The consultation fee cannot be negative.')->assertSee('₹500.00');
    }

    public function test_a_doctor_can_only_change_their_own_fee_whatever_ids_they_send(): void
    {
        [$clinic, $mine] = $this->doctorAt500();
        $theirs = Fixtures::doctor($clinic, ['consultation_fee' => '300.00']);
        $before = Doctor::find($mine->id);

        $this->asDoctor($mine, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => '900', 'doctor_id' => $theirs->id, 'id' => $theirs->id, 'user_id' => $theirs->user_id, 'clinic_id' => 999, 'verification_status' => 'PENDING', 'is_active' => 0])
            ->assertSessionHasNoErrors();

        $this->assertSame('900.00', $this->fee($mine));
        $this->assertSame('300.00', $this->fee($theirs), 'another doctor\'s fee is untouched');
        $fresh = Doctor::find($mine->id);
        $this->assertSame($before->user_id, $fresh->user_id);
        $this->assertSame($before->verification_status, $fresh->verification_status);
        $this->assertEquals($before->is_active, $fresh->is_active, 'mass assignment of other columns is ignored');
    }

    public function test_there_is_no_route_that_takes_a_doctor_id(): void
    {
        [$clinic, $mine] = $this->doctorAt500();
        $theirs = Fixtures::doctor($clinic, ['consultation_fee' => '300.00']);

        $this->asDoctor($mine, $clinic)->put('/doctor/consultation-fee/'.$theirs->id, ['consultation_fee' => '1'])->assertStatus(404);
        $this->asDoctor($mine, $clinic)->put('/doctor/'.$theirs->id.'/consultation-fee', ['consultation_fee' => '1'])->assertStatus(404);
        $this->assertSame('300.00', $this->fee($theirs));
    }

    public function test_other_roles_and_visitors_cannot_use_the_endpoint(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();
        $payload = ['consultation_fee' => '1', 'doctor_id' => $doctor->id];

        $this->asPatient(Fixtures::patient())->put(route('doctor.fee.update'), $payload)->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->put(route('doctor.fee.update'), $payload)->assertForbidden();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->put(route('doctor.fee.update'), $payload)->assertForbidden();
        $this->freshRequest(true);
        $this->put(route('doctor.fee.update'), $payload)->assertRedirect();   // guest: sent to login, nothing changes
        $this->assertSame('500.00', $this->fee($doctor));
    }

    public function test_a_fee_change_is_audit_logged_with_old_fee_new_fee_actor_and_time(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => '800'])->assertSessionHasNoErrors();

        $log = AuditLog::where('action', 'DOCTOR_FEE_UPDATED')->firstOrFail();
        $this->assertSame($doctor->user_id, $log->user_id);
        $this->assertSame('doctor', $log->role);
        $this->assertStringContainsString('500.00', $log->description);
        $this->assertStringContainsString('800.00', $log->description);
        $this->assertNotNull($log->created_at);
        $this->assertSame(1, AuditLog::where('action', 'DOCTOR_FEE_UPDATED')->count());
        foreach (['password', 'email', 'token', '@'] as $sensitive) {
            $this->assertStringNotContainsString($sensitive, $log->description);
        }
    }

    public function test_saving_the_same_fee_again_changes_nothing_and_logs_nothing(): void
    {
        [$clinic, $doctor] = $this->doctorAt500();

        $this->asDoctor($doctor, $clinic)->put(route('doctor.fee.update'), ['consultation_fee' => '500.00'])->assertSessionHas('status');
        $this->assertSame(0, AuditLog::where('action', 'DOCTOR_FEE_UPDATED')->count());
    }
}
