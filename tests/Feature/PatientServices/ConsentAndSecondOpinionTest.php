<?php

namespace Tests\Feature\PatientServices;

use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientConsentEvent;
use App\Models\SecondOpinionRequest;
use App\Services\PatientExtras\ConsentService;
use App\Services\PatientExtras\SecondOpinionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class ConsentAndSecondOpinionTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    /** world + a second doctor at ANOTHER clinic (cross-clinic recipient). */
    private function setUpSecond(): array
    {
        $w = M10Fixtures::world();
        $otherClinic = Fixtures::clinic();
        $w['target'] = Fixtures::doctor($otherClinic);
        $w['otherClinic'] = $otherClinic;

        return $w;
    }

    private function payload(array $w, array $over = []): array
    {
        return $over + ['appointment_id' => $w['appt']->id, 'target_doctor_id' => $w['target']->id, 'reason' => 'I would like another doctor to review my diagnosis.',
            'records' => ['appointment:'.$w['appt']->id, 'prescription:'.$w['rx']->id], 'consent' => '1'];
    }

    private function submit(array $w, array $over = []): SecondOpinionRequest
    {
        return app(SecondOpinionService::class)->submit($w['patient'], $w['patient']->user, $this->payload($w, $over));
    }

    // ---- consent vault ----

    public function test_patient_grants_a_purpose_specific_consent_and_it_is_logged(): void
    {
        $w = M10Fixtures::world();
        $this->asPatient($w['patient'])->post(route('patient.consents.store'), ['purpose' => 'medical_record_sharing', 'categories' => ['diagnosis'], 'recipient_doctor_id' => $w['doctor']->id])->assertRedirect(route('patient.consents.index'));
        $c = PatientConsent::firstOrFail();
        $this->assertSame(['diagnosis'], $c->categories());
        $this->assertSame('ACTIVE', $c->effectiveState());
        $this->assertDatabaseHas('patient_consent_events', ['consent_id' => $c->id, 'event' => 'GRANTED']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'CONSENT_GRANTED']);
        $this->asPatient($w['patient'])->get(route('patient.consents.show', $c))->assertOk()->assertSee('cannot be edited');
    }

    public function test_invalid_purpose_category_doctor_and_past_expiry_are_refused(): void
    {
        $w = M10Fixtures::world();
        $ok = ['purpose' => 'medical_record_sharing', 'categories' => ['diagnosis'], 'recipient_doctor_id' => $w['doctor']->id];
        foreach ([['purpose' => 'everything'], ['categories' => ['all']], ['categories' => []], ['recipient_doctor_id' => 99999], ['expires_at' => '2001-01-01']] as $bad) {
            $this->asPatient($w['patient'])->post(route('patient.consents.store'), $bad + $ok)->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('patient_consents', 0);
    }

    public function test_withdrawal_is_owner_only_idempotent_and_keeps_history(): void
    {
        $w = M10Fixtures::world();
        $c = app(ConsentService::class)->grant($w['patient'], $w['patient']->user, ['purpose' => 'document_sharing', 'categories' => ['document'], 'recipient_doctor_id' => $w['doctor']->id]);

        $this->asPatient(Fixtures::patient())->post(route('patient.consents.withdraw', $c))->assertForbidden();
        $this->assertSame('ACTIVE', $c->refresh()->status);

        $this->asPatient($w['patient'])->post(route('patient.consents.withdraw', $c), ['reason' => 'changed my mind'])->assertRedirect();
        $this->asPatient($w['patient'])->post(route('patient.consents.withdraw', $c))->assertRedirect();
        $this->assertSame('WITHDRAWN', $c->refresh()->status);
        $this->assertSame(1, PatientConsentEvent::where('consent_id', $c->id)->where('event', 'WITHDRAWN')->count());
        $this->assertSame(2, PatientConsentEvent::where('consent_id', $c->id)->count(), 'GRANTED + WITHDRAWN kept');
    }

    public function test_consent_history_cannot_be_edited_or_deleted_even_with_raw_sql(): void
    {
        $w = M10Fixtures::world();
        $c = app(ConsentService::class)->grant($w['patient'], $w['patient']->user, ['purpose' => 'document_sharing', 'categories' => ['document'], 'recipient_doctor_id' => $w['doctor']->id]);
        $e = PatientConsentEvent::firstOrFail();
        try {
            $e->update(['detail' => 'tampered']);
            $this->fail('model update allowed');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(QueryException::class);
        DB::table('patient_consent_events')->where('id', $e->id)->update(['detail' => 'tampered']);
    }

    public function test_access_is_refused_after_withdrawal_after_expiry_for_other_doctors_and_for_uncovered_categories(): void
    {
        $w = M10Fixtures::world();
        $other = Fixtures::doctor($w['clinic']);
        $svc = app(ConsentService::class);
        $c = $svc->grant($w['patient'], $w['patient']->user, ['purpose' => 'medical_record_sharing', 'categories' => ['diagnosis'], 'recipient_doctor_id' => $w['doctor']->id]);

        $this->assertSame('ok', $svc->readUnder($c->id, $w['doctor']->user, 'diagnosis', fn () => 'ok'));
        $this->assertDatabaseHas('patient_consent_events', ['consent_id' => $c->id, 'event' => 'ACCESSED']);

        foreach ([[$other->user, 'diagnosis'], [$w['doctor']->user, 'prescription']] as [$user, $cat]) {
            try {
                $svc->readUnder($c->id, $user, $cat, fn () => 'leak');
                $this->fail('access allowed');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseHas('patient_consent_events', ['consent_id' => $c->id, 'event' => 'DENIED']);   // denials are committed, not rolled back

        $c->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('EXPIRED', $c->refresh()->effectiveState());
        $this->assertDenied(fn () => $svc->readUnder($c->id, $w['doctor']->user, 'diagnosis', fn () => 'leak'));

        $c->update(['expires_at' => null]);
        $svc->withdraw($c, $w['patient']->user);
        $this->assertDenied(fn () => $svc->readUnder($c->id, $w['doctor']->user, 'diagnosis', fn () => 'leak'));
    }

    private function assertDenied(callable $f): void
    {
        try {
            $f();
            $this->fail('expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // ---- second opinion ----

    public function test_patient_submits_a_request_with_explicit_consent_and_the_target_doctor_is_notified(): void
    {
        $w = $this->setUpSecond();
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w))->assertRedirect();
        $r = SecondOpinionRequest::firstOrFail();
        $this->assertSame('PENDING', $r->status);
        $this->assertSame(1, $r->consent_id ? 1 : 0);
        $c = PatientConsent::findOrFail($r->consent_id);
        $this->assertSame($w['target']->id, $c->recipient_doctor_id);
        $this->assertEqualsCanonicalizing(['appointment', 'prescription'], $c->categories());
        $this->assertSame('second_opinion_sharing', $c->purpose);
        $this->assertSame(2, DB::table('second_opinion_records')->where('request_id', $r->id)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $w['target']->user_id, 'type' => 'second_opinion_submitted']);
    }

    public function test_submission_validation_consent_same_doctor_foreign_records_and_duplicates(): void
    {
        $w = $this->setUpSecond();
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w, ['consent' => null]))->assertSessionHasErrors('consent');
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w, ['target_doctor_id' => $w['doctor']->id]))->assertSessionHasErrors('target_doctor_id');
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w, ['reason' => 'short']))->assertSessionHasErrors('reason');
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w, ['records' => []]))->assertSessionHasErrors('records');
        $stranger = M10Fixtures::world();
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w, ['records' => ['prescription:'.$stranger['rx']->id]]))->assertSessionHasErrors('records');
        $this->asPatient(Fixtures::patient())->post(route('patient.second-opinions.store'), $this->payload($w))->assertSessionHasErrors('appointment_id');
        $this->assertDatabaseCount('second_opinion_requests', 0);
        $this->assertDatabaseCount('patient_consents', 0);

        $this->submit($w);
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.store'), $this->payload($w))->assertSessionHasErrors('target_doctor_id');
        $this->assertDatabaseCount('second_opinion_requests', 1);
        $this->assertDatabaseCount('patient_consents', 1);
    }

    public function test_records_of_a_different_family_member_cannot_be_attached(): void
    {
        $patient = Fixtures::patient();
        $fm = Fixtures::familyMember($patient);
        $own = M10Fixtures::world($patient);
        $relative = M10Fixtures::world($patient, $own['clinic'], $own['doctor'], $fm->id, '11:00:00');
        $own['target'] = Fixtures::doctor(Fixtures::clinic());

        $this->asPatient($patient)->post(route('patient.second-opinions.store'), $this->payload($own, ['records' => ['prescription:'.$relative['rx']->id]]))->assertSessionHasErrors('records');
        $this->assertDatabaseCount('second_opinion_requests', 0);
    }

    public function test_full_workflow_accept_read_records_complete_and_patient_sees_the_response(): void
    {
        $w = $this->setUpSecond();
        $r = $this->submit($w);

        $this->asDoctor($w['target'], $w['otherClinic'])->get(route('doctor.second-opinions.show', $r))->assertOk()->assertDontSee('Shared records');
        $this->asDoctor($w['target'], $w['otherClinic'])->post(route('doctor.second-opinions.accept', $r))->assertRedirect();
        $this->assertSame('ACCEPTED', $r->refresh()->status);

        $this->asDoctor($w['target'], $w['otherClinic'])->get(route('doctor.second-opinions.show', $r))->assertOk()->assertSee('Shared records')->assertSee($w['item']->medicine_name);
        $this->assertDatabaseHas('patient_consent_events', ['consent_id' => $r->consent_id, 'event' => 'ACCESSED']);

        $this->asDoctor($w['target'], $w['otherClinic'])->post(route('doctor.second-opinions.respond', $r), ['opinion_text' => 'The plan looks reasonable to me.'])->assertRedirect();
        $this->assertSame('REVIEWED', $r->refresh()->status);
        $this->assertNull($r->open_key);
        $this->asPatient($w['patient'])->get(route('patient.second-opinions.show', $r))->assertOk()->assertSee('The plan looks reasonable');
        $this->asDoctor($w['target'], $w['otherClinic'])->get(route('doctor.second-opinions.show', $r))->assertOk()->assertDontSee('Shared records');   // access ends at completion
        $this->assertDatabaseHas('notifications', ['user_id' => $w['patient']->user_id, 'type' => 'second_opinion_completed']);
    }

    public function test_only_the_addressed_doctor_can_see_or_act_on_a_request(): void
    {
        $w = $this->setUpSecond();
        $r = $this->submit($w);
        $bystander = Fixtures::doctor($w['clinic']);
        $this->asDoctor($bystander, $w['clinic'])->get(route('doctor.second-opinions.show', $r))->assertForbidden();
        $this->asDoctor($bystander, $w['clinic'])->post(route('doctor.second-opinions.accept', $r))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.second-opinions.show', $r))->assertForbidden();    // the ORIGINAL doctor gains nothing either
        $this->asDoctor($bystander, $w['clinic'])->get(route('doctor.second-opinions.index'))->assertOk()->assertDontSee($w['patient']->full_name);
        $this->asPatient(Fixtures::patient())->get(route('patient.second-opinions.show', $r))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($w['clinic']))->get(route('doctor.second-opinions.index'))->assertForbidden();
        $this->assertSame('PENDING', $r->refresh()->status);
    }

    public function test_status_transitions_are_enforced(): void
    {
        $w = $this->setUpSecond();
        $svc = app(SecondOpinionService::class);
        $r = $this->submit($w);
        $u = $w['target']->user;

        $this->expectsValidationFailure(fn () => $svc->complete($u, $r, 'Cannot complete a pending request.'));   // PENDING -> REVIEWED is illegal
        $svc->accept($u, $r);
        $this->expectsValidationFailure(fn () => $svc->accept($u, $r->refresh()));
        $this->expectsValidationFailure(fn () => $svc->decline($u, $r->refresh()));
        $this->expectsValidationFailure(fn () => $svc->cancel($w['patient']->user, $r->refresh()));       // patients cancel only PENDING
        $svc->complete($u, $r->refresh(), 'A written opinion of sufficient length.');
        $this->expectsValidationFailure(fn () => $svc->complete($u, $r->refresh(), 'Second completion attempt text.'));
        $this->assertSame('REVIEWED', $r->refresh()->status);
    }

    private function expectsValidationFailure(callable $f): void
    {
        try {
            $f();
            $this->fail('expected a ValidationException');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_decline_and_patient_cancel_free_the_slot_and_decline_gives_no_record_access(): void
    {
        $w = $this->setUpSecond();
        $svc = app(SecondOpinionService::class);
        $r = $this->submit($w);
        $svc->decline($w['target']->user, $r, 'Not my specialty.');
        $this->assertSame('DECLINED', $r->refresh()->status);
        $this->assertNull($r->open_key);
        $this->assertDenied(fn () => $svc->recordsFor($w['target']->user, $r));

        $r2 = $this->submit($w);                                          // a new request is allowed once the first is closed
        $this->asPatient($w['patient'])->post(route('patient.second-opinions.cancel', $r2))->assertRedirect();
        $this->assertSame('CANCELLED', $r2->refresh()->status);
        $this->assertSame('WITHDRAWN', PatientConsent::findOrFail($r2->consent_id)->status);
    }

    public function test_withdrawing_consent_stops_the_doctors_access_and_cancels_the_open_request(): void
    {
        $w = $this->setUpSecond();
        $svc = app(SecondOpinionService::class);
        $r = $this->submit($w);
        $svc->accept($w['target']->user, $r);
        $this->assertNotEmpty($svc->recordsFor($w['target']->user, $r->refresh())['prescriptions']);

        $this->asPatient($w['patient'])->post(route('patient.consents.withdraw', $r->consent_id))->assertRedirect();

        $this->assertSame('CANCELLED', $r->refresh()->status);
        $this->assertDenied(fn () => $svc->recordsFor($w['target']->user, $r));
        $this->asDoctor($w['target'], $w['otherClinic'])->get(route('doctor.second-opinions.show', $r))->assertOk()->assertDontSee('Shared records');
        $this->assertDatabaseHas('notifications', ['user_id' => $w['target']->user_id, 'type' => 'consent_withdrawn']);
    }

    public function test_consent_expiry_blocks_records_and_completion(): void
    {
        $w = $this->setUpSecond();
        $svc = app(SecondOpinionService::class);
        $r = $this->submit($w);
        $svc->accept($w['target']->user, $r);
        PatientConsent::findOrFail($r->consent_id)->update(['expires_at' => now()->subMinute()]);
        $this->assertDenied(fn () => $svc->recordsFor($w['target']->user, $r->refresh()));
        $this->expectsValidationFailure(fn () => $svc->complete($w['target']->user, $r->refresh(), 'Opinion written after the consent expired.'));
        $this->assertSame('ACCEPTED', $r->refresh()->status);
    }

    public function test_existing_status_vocabulary_is_preserved_and_only_cancelled_was_added(): void
    {
        $col = DB::selectOne("SELECT COLUMN_TYPE t FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'second_opinion_requests' AND column_name = 'status'")->t;
        $this->assertSame("enum('PENDING','ACCEPTED','DECLINED','REVIEWED','CANCELLED')", $col);
        $this->assertSame(['ACCEPTED', 'DECLINED', 'CANCELLED'], SecondOpinionService::TRANSITIONS['PENDING']);
    }

    public function test_the_patients_own_consent_pages_are_private(): void
    {
        $w = M10Fixtures::world();
        $c = app(ConsentService::class)->grant($w['patient'], $w['patient']->user, ['purpose' => 'document_sharing', 'categories' => ['document'], 'recipient_doctor_id' => $w['doctor']->id]);
        $this->asPatient(Fixtures::patient())->get(route('patient.consents.show', $c))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('patient.consents.index'))->assertForbidden();
        $this->asPatient($w['patient'])->get(route('patient.consents.index'))->assertOk()->assertSee('Document sharing');
    }
}
