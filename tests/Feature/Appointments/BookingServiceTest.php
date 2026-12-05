<?php

namespace Tests\Feature\Appointments;

use App\Mail\AppointmentMail;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentStatusHistory;
use App\Models\AppointmentWaitlistEntry;
use App\Models\DoctorLeave;
use App\Models\FamilyMember;
use App\Models\Notification;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\WaitlistService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class BookingServiceTest extends TestCase
{
    use RefreshDatabase;

    private const MON = '2030-01-14';
    private BookingService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2030-01-14 08:00:00', 'Asia/Kolkata'));
        $this->svc = app(BookingService::class);
    }

    private function request($patient, $doctor, $clinic, string $time = '10:00', string $date = self::MON, array $extra = []): AppointmentRequest
    {
        Fixtures::livesWhereClinicIs($patient, $clinic);   // patients may only request clinics of their own city
        return $this->svc->createRequest($patient, $patient->user, array_merge([
            'doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'requested_date' => $date, 'requested_time' => $time, 'reason' => 'checkup',
        ], $extra));
    }

    private function approve(AppointmentRequest $r, $clinic): Appointment
    {
        $rec = Fixtures::receptionist($clinic);

        return $this->svc->approveRequest($r, $rec->user, $rec->id);
    }

    private function assertBookingError(callable $fn, string $contains, ?int $status = null): void
    {
        try {
            $fn();
            $this->fail('BookingException expected');
        } catch (BookingException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
            if ($status) {
                $this->assertSame($status, $e->status);
            }
        }
    }

    // ------------------------------------------------------------- requests

    public function test_patient_request_is_created_pending_and_holds_no_slot(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();

        $r = $this->request($patient, $doctor, $clinic);

        $this->assertSame('PENDING', $r->status);
        $this->assertSame('10:00:00', $r->requested_time);
        $this->assertSame(0, Appointment::count());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $patient->user_id, 'action' => 'APPOINTMENT_REQUEST_CREATED']);
    }

    public function test_invalid_requests_are_rejected_with_friendly_messages(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $other = Fixtures::patient();
        $stranger = Fixtures::familyMember($other, ['full_name' => 'Not Mine']);

        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00', '2030-01-07'), 'in the past');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00', '2030-01-15'), 'does not see patients');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:07'), "not one of the doctor's available slots");
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '07:00'), "not one of the doctor's available slots");
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00', '2035-06-04'), 'too far');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00', 'not-a-date'), 'valid date');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '99:99'), 'valid time');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, Fixtures::clinic()), 'not associated');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00', self::MON, ['family_member_id' => $stranger->id]), 'Family member not found');
        $this->assertSame(0, AppointmentRequest::count());
    }

    public function test_requesting_a_taken_slot_or_a_day_on_leave_fails(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:00:00');
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '10:00'), 'no longer available', 409);

        DoctorLeave::create(['doctor_id' => $doctor->id, 'leave_date' => self::MON]);
        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic, '11:00'), 'on leave');
    }

    public function test_a_patient_cannot_send_the_same_request_twice(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $this->request($patient, $doctor, $clinic);

        $this->assertBookingError(fn () => $this->request($patient, $doctor, $clinic), 'already have a request', 409);
    }

    public function test_a_family_member_request_is_accepted_for_the_owner_only(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $fm = Fixtures::familyMember($patient, ['full_name' => 'Fictional Child']);

        $r = $this->request($patient, $doctor, $clinic, '10:00', self::MON, ['family_member_id' => $fm->id]);
        $this->assertSame($fm->id, $r->family_member_id);
    }

    // ------------------------------------------------------------- approval

    public function test_approving_creates_a_confirmed_appointment_with_code_end_time_history_and_notifications(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);

        $a = $this->approve($r, $clinic);

        $this->assertSame('CONFIRMED', $a->status);
        $this->assertMatchesRegularExpression('/^APT-[2-9A-HJKMNP-Z]{8}$/', $a->booking_code);
        $this->assertSame('10:00:00', $a->appointment_time);
        $this->assertSame('10:15:00', $a->end_time);
        $this->assertSame($r->id, $a->request_id);
        $this->assertSame("{$doctor->id}-2030-01-14-10:00:00", $a->active_slot_key);
        $this->assertSame('APPROVED', $r->refresh()->status);
        $this->assertNotNull($r->receptionist_id);

        $h = AppointmentStatusHistory::where('appointment_id', $a->id)->get();
        $this->assertCount(1, $h);
        $this->assertSame(['BOOKED', null, 'CONFIRMED'], [$h[0]->event, $h[0]->from_status, $h[0]->to_status]);

        $n = Notification::where('user_id', $patient->user_id)->first();
        $this->assertSame('appointment_approved', $n->type);
        $this->assertSame('appointment', $n->category);
        $this->assertStringContainsString($a->booking_code, $n->message);
        Mail::assertQueued(AppointmentMail::class, fn ($m) => $m->hasTo($patient->user->email) && $m->heading === 'Appointment Approved');
        $this->assertDatabaseHas('audit_logs', ['action' => 'APPOINTMENT_APPROVED']);
    }

    public function test_notification_preferences_are_honoured(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        \App\Models\NotificationPreference::create(['user_id' => $patient->user_id, 'category' => 'appointment', 'enabled' => 0]);

        $this->approve($this->request($patient, $doctor, $clinic), $clinic);

        $this->assertSame(0, Notification::where('user_id', $patient->user_id)->count());
        Mail::assertNothingQueued();
    }

    public function test_booking_ids_are_unique(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $codes = [];
        foreach (['09:00', '09:15', '09:30', '09:45', '10:00'] as $t) {
            $codes[] = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, $t), $clinic)->booking_code;
        }
        $this->assertCount(5, array_unique($codes));
    }

    public function test_second_approval_for_the_same_slot_is_refused_and_the_request_stays_open(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $r1 = $this->request(Fixtures::patient(), $doctor, $clinic);
        $r2 = $this->request(Fixtures::patient(), $doctor, $clinic);
        $this->approve($r1, $clinic);

        $this->assertBookingError(fn () => $this->approve($r2, $clinic), 'no longer available', 409);

        $this->assertSame('PENDING', $r2->refresh()->status);
        $this->assertSame(1, Appointment::count());
    }

    public function test_partial_overlap_with_an_existing_longer_appointment_is_refused(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $existing = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:00:00');
        $existing->forceFill(['end_time' => '10:30:00'])->save();      // 30-minute visit booked earlier
        // the request was valid when made (before the long visit existed)
        $existing->forceFill(['status' => 'CANCELLED'])->save();
        $r = $this->request($patient, $doctor, $clinic, '10:15');
        $existing->forceFill(['status' => 'CONFIRMED'])->save();

        $this->assertBookingError(fn () => $this->approve($r, $clinic), 'no longer available', 409);
        $this->assertSame(1, Appointment::count());
    }

    public function test_back_to_back_appointments_are_allowed(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $a = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, '10:00'), $clinic);
        $b = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, '10:15'), $clinic);

        $this->assertSame($a->end_time, $b->appointment_time);
    }

    public function test_changing_the_doctors_duration_later_cannot_create_an_overlap(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        Fixtures::duration($doctor, 30);
        $first = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, '10:00'), $clinic);   // 10:00-10:30
        $this->assertSame('10:30:00', $first->end_time);

        Fixtures::duration($doctor, 15);                                   // now 10:15 is a valid slot START for 15-minute slots
        $this->assertBookingError(fn () => $this->request(Fixtures::patient(), $doctor, $clinic, '10:15'), 'no longer available', 409);
        $adjacent = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, '10:30'), $clinic);   // starts exactly when the 30-minute visit ends
        $this->assertSame('10:30:00', $adjacent->appointment_time);
    }

    public function test_requests_in_status_rejected_cancelled_approved_cannot_be_approved_again(): void
    {
        [$clinic, $doctor] = Fixtures::bookable();
        $r = $this->request(Fixtures::patient(), $doctor, $clinic);
        $this->approve($r, $clinic);
        $this->assertBookingError(fn () => $this->approve($r->refresh(), $clinic), 'Cannot approve a request in status APPROVED', 409);

        $r2 = $this->request(Fixtures::patient(), $doctor, $clinic, '11:00');
        $rec = Fixtures::receptionist($clinic);
        $this->svc->rejectRequest($r2, $rec->user, $rec->id, 'Doctor unavailable');
        $this->assertBookingError(fn () => $this->approve($r2->refresh(), $clinic), 'status REJECTED', 409);
    }

    // ------------------------------------------------------------- reject / reschedule request

    public function test_reject_sets_status_reason_and_notifies(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);
        $rec = Fixtures::receptionist($clinic);

        $this->svc->rejectRequest($r, $rec->user, $rec->id, 'Fully booked');

        $r->refresh();
        $this->assertSame(['REJECTED', 'Fully booked', $rec->id], [$r->status, $r->decision_note, $r->receptionist_id]);
        $n = Notification::where('user_id', $patient->user_id)->first();
        $this->assertSame('appointment_rejected', $n->type);
        $this->assertStringContainsString('Fully booked', $n->message);
        $this->assertBookingError(fn () => $this->svc->rejectRequest($r, $rec->user, $rec->id, 'x'), 'Only pending', 409);
    }

    public function test_rescheduling_a_request_validates_the_new_slot_and_it_can_still_be_approved(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic, '10:00');
        $rec = Fixtures::receptionist($clinic);
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '11:00:00');

        $this->assertBookingError(fn () => $this->svc->rescheduleRequest($r, $rec->user, $rec->id, self::MON, '11:00'), 'no longer available', 409);
        $this->assertBookingError(fn () => $this->svc->rescheduleRequest($r, $rec->user, $rec->id, self::MON, '10:07'), 'available slots');

        $this->svc->rescheduleRequest($r, $rec->user, $rec->id, self::MON, '11:15');
        $this->assertSame('RESCHEDULED', $r->refresh()->status);
        $this->assertSame('11:15:00', $r->requested_time);

        $a = $this->approve($r, $clinic);                                   // fixes the original dead-end
        $this->assertSame('11:15:00', $a->appointment_time);
    }

    // ------------------------------------------------------------- cancel + slot reuse

    public function test_cancelling_frees_the_slot_for_reuse_records_history_and_syncs_the_request(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);
        $a = $this->approve($r, $clinic);
        $this->assertNotNull($a->active_slot_key);

        $this->svc->cancel($a, $patient->user, 'Feeling better');

        $a->refresh();
        $this->assertSame('CANCELLED', $a->status);
        $this->assertSame('Feeling better', $a->cancellation_reason);
        $this->assertNull($a->active_slot_key);
        $this->assertSame('CANCELLED', $r->refresh()->status);
        $last = AppointmentStatusHistory::where('appointment_id', $a->id)->orderByDesc('id')->first();
        $this->assertSame(['CANCELLED', 'CONFIRMED', 'CANCELLED', 'patient'], [$last->event, $last->from_status, $last->to_status, $last->actor_role]);

        $again = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic), $clinic);      // slot reuse
        $this->assertSame('10:00:00', $again->appointment_time);
        $this->assertSame(2, Appointment::count());
    }

    public function test_cancellation_rules_per_role_and_status(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);

        $a = $this->approve($this->request($patient, $doctor, $clinic, '09:00'), $clinic);
        $a->forceFill(['status' => 'CHECKED_IN'])->save();
        $this->assertBookingError(fn () => $this->svc->cancel($a, $patient->user), 'cannot be cancelled', 409);   // patient: CONFIRMED only
        $this->svc->cancel($a, $rec->user);                                                                       // staff: CHECKED_IN ok
        $this->assertSame('CANCELLED', $a->refresh()->status);
        $this->assertBookingError(fn () => $this->svc->cancel($a, $rec->user), 'already cancelled', 409);

        foreach (['IN_CONSULTATION', 'COMPLETED', 'NO_SHOW'] as $i => $status) {
            $b = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, ['09:15', '09:30', '09:45'][$i]), $clinic);
            $b->forceFill(['status' => $status])->save();
            $this->assertBookingError(fn () => $this->svc->cancel($b, $rec->user), 'cannot be cancelled', 409);
        }
    }

    public function test_cancelling_a_request_cancels_the_approved_appointment_behind_it(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);
        $a = $this->approve($r, $clinic);

        $this->svc->cancelRequest($r, $patient->user, 'Changed my mind');

        $this->assertSame('CANCELLED', $a->refresh()->status);           // the original left the appointment (and its slot) booked
        $this->assertSame('CANCELLED', $r->refresh()->status);
    }

    public function test_cancelling_open_requests_and_refusing_finished_ones(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);
        $this->svc->cancelRequest($r, $patient->user);
        $this->assertSame('CANCELLED', $r->refresh()->status);
        $this->assertBookingError(fn () => $this->svc->cancelRequest($r, $patient->user), 'cannot be cancelled', 409);
    }

    // ------------------------------------------------------------- waitlist integration

    public function test_freeing_a_slot_notifies_the_first_matching_waitlist_entry_only(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);
        $w1 = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $w2 = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $wl = app(WaitlistService::class);
        $e1 = $wl->join($w1, $w1->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '09:30', 'preferred_time_end' => '10:30']);
        $this->travel(1)->minutes();
        $e2 = $wl->join($w2, $w2->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '09:00', 'preferred_time_end' => '12:00']);
        $outsider = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $outside = $wl->join($outsider, $outsider->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '11:00', 'preferred_time_end' => '11:45']);

        $this->svc->cancel($a, $patient->user);

        $this->assertSame('NOTIFIED', $e1->refresh()->status);
        $this->assertNotNull($e1->notified_at);
        $this->assertSame('WAITING', $e2->refresh()->status);
        $this->assertSame('WAITING', $outside->refresh()->status);
        $this->assertSame('waitlist_availability', Notification::where('user_id', $w1->user_id)->value('type'));
    }

    public function test_claiming_a_notified_slot_books_it_and_a_taken_slot_returns_the_entry_to_waiting(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $w = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $wl = app(WaitlistService::class);
        $e = $wl->join($w, $w->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '10:15']);

        $this->assertBookingError(fn () => $wl->claim($e, $w->user), 'no available slot to claim', 409);    // still WAITING

        $e->forceFill(['status' => 'NOTIFIED'])->save();
        $a = $wl->claim($e, $w->user);
        $this->assertSame('10:00:00', $a->appointment_time);
        $this->assertSame('BOOKED', $e->refresh()->status);
        $this->assertSame('Claimed from waitlist', $a->reason);

        // both slots in the window are now taken -> a second claimant gets nothing and goes back to WAITING
        Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '10:15:00');
        $w2 = Fixtures::livesWhereClinicIs(Fixtures::patient(), $clinic);
        $e2 = $wl->join($w2, $w2->user, ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '10:00', 'preferred_time_end' => '10:15']);
        $e2->forceFill(['status' => 'NOTIFIED'])->save();
        $this->assertNull($wl->claim($e2, $w2->user));
        $this->assertSame('WAITING', $e2->refresh()->status);
    }

    public function test_waitlist_join_validation(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $wl = app(WaitlistService::class);
        $base = ['doctor_id' => $doctor->id, 'clinic_id' => $clinic->id, 'preferred_date' => self::MON, 'preferred_time_start' => '09:00', 'preferred_time_end' => '10:00'];

        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, [...$base, 'preferred_date' => '2030-01-01']), 'cannot be in the past');
        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, [...$base, 'preferred_time_start' => '10:00', 'preferred_time_end' => '09:00']), 'must be before');
        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, [...$base, 'clinic_id' => Fixtures::clinic(['state_id' => $clinic->state_id, 'city_id' => $clinic->city_id, 'area_id' => $clinic->area_id])->id]), 'not associated');   // same city, but this doctor does not work there
        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, [...$base, 'clinic_id' => Fixtures::clinic()->id]), 'not available in your city');
        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, [...$base, 'preferred_date' => 'x']), 'YYYY-MM-DD');

        $wl->join($patient, $patient->user, $base);
        $this->assertBookingError(fn () => $wl->join($patient, $patient->user, $base), 'already on the waitlist', 409);

        $e = AppointmentWaitlistEntry::first();
        $wl->cancel($e, $patient->user);
        $this->assertSame('CANCELLED', $e->refresh()->status);
        $this->assertBookingError(fn () => $wl->cancel($e, $patient->user), 'Cannot cancel', 409);
    }

    // ------------------------------------------------------------- reschedule appointment

    public function test_rescheduling_moves_the_same_appointment_and_records_old_and_new_times(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);
        $rec = Fixtures::receptionist($clinic);
        $a->forceFill(['reminder_sent_at' => now()])->save();

        $moved = $this->svc->reschedule($a, self::MON, '11:00', $rec->user, 'Doctor request');

        $this->assertSame($a->id, $moved->id);
        $this->assertSame(['11:00:00', '11:15:00', null], [$moved->appointment_time, $moved->end_time, $moved->reminder_sent_at]);
        $this->assertSame("{$doctor->id}-2030-01-14-11:00:00", $moved->active_slot_key);
        $this->assertSame("{$doctor->id}-2030-01-14-11:00:00", \Illuminate\Support\Facades\DB::table('appointments')->where('id', $a->id)->value('active_slot_key'), 'the DB trigger moved the slot key');
        $this->assertSame(1, Appointment::count());
        $h = AppointmentStatusHistory::where('appointment_id', $a->id)->where('event', 'RESCHEDULED')->first();
        $this->assertSame(['10:00:00', '11:00:00', 'Doctor request', 'receptionist'], [$h->old_time, $h->new_time, $h->note, $h->actor_role]);
        $this->assertSame('appointment_rescheduled', Notification::where('user_id', $patient->user_id)->orderByDesc('id')->value('type'));

        // the freed 10:00 slot can be booked again
        $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, '10:00'), $clinic);
    }

    public function test_rescheduling_to_another_day_works_and_validates_that_day(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);
        $rec = Fixtures::receptionist($clinic);

        $this->assertBookingError(fn () => $this->svc->reschedule($a, '2030-01-15', '10:00', $rec->user), 'does not see patients');
        $this->assertSame(self::MON, $a->refresh()->appointment_date->toDateString());

        $moved = $this->svc->reschedule($a, '2030-01-21', '09:30', $rec->user);
        $this->assertSame('2030-01-21', $moved->appointment_date->toDateString());
    }

    public function test_rescheduling_into_a_booked_or_overlapping_slot_fails_and_leaves_the_original_untouched(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->approve($this->request($patient, $doctor, $clinic, '10:00'), $clinic);
        $other = Fixtures::appointment(Fixtures::patient(), $doctor, $clinic, self::MON, '11:00:00');
        $other->forceFill(['end_time' => '11:30:00'])->save();

        $this->assertBookingError(fn () => $this->svc->reschedule($a, self::MON, '11:00', $rec->user), 'no longer available', 409);
        $this->assertBookingError(fn () => $this->svc->reschedule($a, self::MON, '11:15', $rec->user), 'no longer available', 409);   // inside 11:00-11:30
        $this->assertBookingError(fn () => $this->svc->reschedule($a, self::MON, '10:00', $rec->user), 'different date or time');
        $this->assertBookingError(fn () => $this->svc->reschedule($a, self::MON, '08:00', $rec->user), 'available slots');

        $a->refresh();
        $this->assertSame('10:00:00', $a->appointment_time);
        $this->assertNotNull($a->active_slot_key);
    }

    public function test_a_longer_appointment_can_shift_by_less_than_its_own_length(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Fixtures::duration($doctor, 30);
        $rec = Fixtures::receptionist($clinic);
        $a = $this->approve($this->request($patient, $doctor, $clinic, '10:00'), $clinic);     // 10:00-10:30

        $moved = $this->svc->reschedule($a, self::MON, '10:30', $rec->user);                   // adjacent slot: allowed
        $this->assertSame('10:30:00', $moved->appointment_time);
    }

    public function test_only_confirmed_appointments_can_be_rescheduled(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        foreach (['CHECKED_IN', 'COMPLETED', 'CANCELLED', 'NO_SHOW'] as $i => $status) {
            $a = $this->approve($this->request(Fixtures::patient(), $doctor, $clinic, ['09:00', '09:15', '09:30', '09:45'][$i]), $clinic);
            $a->forceFill(['status' => $status])->save();
            $this->assertBookingError(fn () => $this->svc->reschedule($a, self::MON, '11:30', $rec->user), 'Only confirmed', 409);
        }
    }

    // ------------------------------------------------------------- status management + history

    public function test_the_original_status_transition_table_is_enforced(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);

        $this->assertBookingError(fn () => $this->svc->changeStatus($a, 'COMPLETED', $rec->user), 'Invalid transition CONFIRMED -> COMPLETED');
        $this->assertBookingError(fn () => $this->svc->changeStatus($a, 'IN_CONSULTATION', $rec->user), 'Invalid transition');
        $this->assertBookingError(fn () => $this->svc->changeStatus($a, 'BOGUS', $rec->user), 'Invalid transition');

        foreach (['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'] as $to) {
            $a = $this->svc->changeStatus($a, $to, $rec->user);
            $this->assertSame($to, $a->status);
        }
        foreach (['CONFIRMED', 'CHECKED_IN', 'NO_SHOW'] as $to) {
            $this->assertBookingError(fn () => $this->svc->changeStatus($a, $to, $rec->user), 'Invalid transition COMPLETED');
        }
        $this->assertBookingError(fn () => $this->svc->changeStatus($a, 'CANCELLED', $rec->user), 'cannot be cancelled', 409);   // cancel path

        $trail = AppointmentStatusHistory::where('appointment_id', $a->id)->orderBy('id')->get()->map(fn ($h) => [$h->event, $h->from_status, $h->to_status])->all();
        $this->assertSame([['BOOKED', null, 'CONFIRMED'], ['STATUS_CHANGE', 'CONFIRMED', 'CHECKED_IN'], ['STATUS_CHANGE', 'CHECKED_IN', 'IN_CONSULTATION'], ['STATUS_CHANGE', 'IN_CONSULTATION', 'COMPLETED']], $trail);
    }

    public function test_no_show_frees_the_slot_and_is_terminal(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);

        $a = $this->svc->changeStatus($a, 'NO_SHOW', $rec->user);

        $this->assertNull($a->refresh()->active_slot_key);
        $this->assertBookingError(fn () => $this->svc->changeStatus($a, 'CHECKED_IN', $rec->user), 'Invalid transition NO_SHOW');
        $this->approve($this->request(Fixtures::patient(), $doctor, $clinic), $clinic);                  // reuse
    }

    public function test_changing_status_to_cancelled_goes_through_the_cancel_path(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $rec = Fixtures::receptionist($clinic);
        $r = $this->request($patient, $doctor, $clinic);
        $a = $this->approve($r, $clinic);

        $this->svc->changeStatus($a, 'CANCELLED', $rec->user);

        $this->assertSame('CANCELLED', $r->refresh()->status);
        $this->assertSame('appointment_cancelled', Notification::where('user_id', $patient->user_id)->orderByDesc('id')->value('type'));
    }

    // ------------------------------------------------------------- integrity

    public function test_a_failure_while_booking_rolls_everything_back(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        $r = $this->request($patient, $doctor, $clinic);
        AppointmentStatusHistory::creating(fn () => throw new \RuntimeException('simulated history failure'));

        try {
            $this->approve($r, $clinic);
            $this->fail('exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated history failure', $e->getMessage());
        } finally {
            AppointmentStatusHistory::flushEventListeners();
        }

        $this->assertSame(0, Appointment::count(), 'no half-created appointment');
        $this->assertSame('PENDING', $r->refresh()->status, 'request must not be marked approved');
    }

    public function test_status_and_slot_key_cannot_be_mass_assigned(): void
    {
        $a = new Appointment(['status' => 'COMPLETED', 'active_slot_key' => 'x', 'booking_code' => 'APT-HACK', 'patient_id' => 1]);
        $this->assertNull($a->status);
        $this->assertNull($a->active_slot_key);
        $this->assertNull($a->booking_code);
        $this->assertSame(1, $a->patient_id);

        $r = new AppointmentRequest(['status' => 'APPROVED', 'receptionist_id' => 5, 'decision_note' => 'x']);
        $this->assertNull($r->status);
        $this->assertNull($r->receptionist_id);
        $w = new AppointmentWaitlistEntry(['status' => 'BOOKED']);
        $this->assertNull($w->status);
    }

    public function test_a_mail_outage_does_not_block_or_undo_a_booking(): void
    {
        [$clinic, $doctor, $patient] = Fixtures::bookable();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $a = $this->approve($this->request($patient, $doctor, $clinic), $clinic);

        $this->assertSame('CONFIRMED', $a->refresh()->status);
    }
}
