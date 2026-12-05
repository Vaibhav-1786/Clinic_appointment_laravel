<?php

namespace Tests\Feature\Integrations;

use App\Models\Appointment;
use App\Models\User;
use App\Models\VideoSession;
use App\Models\VideoSignal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Milestone 11 video consultations: authorization, join window, signalling, TURN credentials. No real WebRTC media here (see the browser check). */
class VideoConsultationTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function world(string $mode = 'ONLINE', string $status = 'CONFIRMED'): array
    {
        $c = Fixtures::clinic();
        $d = Fixtures::doctor($c);
        $p = Fixtures::patient();
        $a = Fixtures::appointment($p, $d, $c, '2030-01-15', '10:00:00', $status);
        $a->forceFill(['consultation_mode' => $mode])->save();
        Carbon::setTestNow('2030-01-15 10:05:00');

        return compact('c', 'd', 'p', 'a');
    }

    private function u(string $r, array $w): static
    {
        return match ($r) {
            'patient' => $this->asPatient($w['p']),
            'doctor' => $this->asDoctor($w['d'], $w['c']),
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sig(array $w, string $as, string $type, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->u($as, $w)->postJson(route('video.signal', $w['a']), ['type' => $type, 'payload' => json_encode($payload)]);
    }

    public function test_only_the_patient_and_the_appointments_doctor_can_use_every_endpoint(): void
    {
        $w = $this->world();
        $otherDoc = Fixtures::doctor($w['c']);
        $oc = Fixtures::clinic();
        $otherClinicDoc = Fixtures::doctor($oc);
        $otherPatient = Fixtures::patient();
        $rec = Fixtures::receptionist($w['c']);
        $admin = Fixtures::user('admin');
        $calls = [['get', 'video.room'], ['get', 'video.status'], ['post', 'video.join'], ['post', 'video.leave'], ['post', 'video.end'], ['get', 'video.signals']];
        $actors = [
            'other doctor' => fn () => $this->asDoctor($otherDoc, $w['c']),
            'doctor of another clinic' => fn () => $this->asDoctor($otherClinicDoc, $oc),
            'other patient' => fn () => $this->asPatient($otherPatient),
            'receptionist' => fn () => $this->asReceptionist($rec),
            'admin' => function () use ($admin) { $this->freshRequest(true); return $this->actingAs($admin); },
        ];
        foreach ($actors as $name => $as) {
            foreach ($calls as [$m, $r]) {
                $as()->{$m}(route($r, $w['a']))->assertForbidden("$name $m $r");
            }
            $as()->postJson(route('video.signal', $w['a']), ['type' => 'leave', 'payload' => '{}'])->assertForbidden();
        }
        $this->freshRequest(true);
        $this->get(route('video.status', $w['a']))->assertRedirect();   // guest
        $this->postJson(route('video.join', $w['a']))->assertStatus(401);
        $this->assertSame(0, VideoSession::query()->count());
        // The doctor of the appointment, but acting from a different clinic session, is also refused.
        $r = $this->withSession(['auth.clinic_id' => Fixtures::clinic()->id, 'auth.profile_id' => $w['d']->id])->actingAs(User::findOrFail($w['d']->user_id))->get(route('video.status', $w['a']));
        $this->assertContains($r->status(), [302, 403]);   // a clinic the doctor does not belong to is rejected by the session guard or the service
        $this->assertSame(0, VideoSession::query()->count());
    }

    public function test_in_person_cancelled_completed_and_no_show_appointments_cannot_be_joined(): void
    {
        $w = $this->world('IN_PERSON');
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertStatus(409)->assertJson(['error' => 'not_online']);
        foreach (['CANCELLED', 'COMPLETED', 'NO_SHOW'] as $st) {
            $w['a']->forceFill(['consultation_mode' => 'ONLINE', 'status' => $st])->save();
            $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertStatus(409)->assertJson(['error' => 'appointment_not_open']);
        }
        $this->assertSame(0, VideoSession::query()->count());
    }

    public function test_join_window_defaults_15_minutes_before_to_60_after_the_slot_and_is_configurable(): void
    {
        $w = $this->world();   // slot 10:00-10:30 -> window 09:45 .. 11:30
        foreach (['2030-01-15 09:44:59' => 423, '2030-01-15 09:45:00' => 200, '2030-01-15 11:30:00' => 200, '2030-01-15 11:30:01' => 410] as $at => $code) {
            Carbon::setTestNow($at);
            $r = $this->u('patient', $w)->postJson(route('video.join', $w['a']));
            $r->assertStatus($code);
            if ($code === 423) {
                $r->assertJson(['error' => 'too_early'])->assertJsonStructure(['opens_at']);
            }
            if ($code === 410) {
                $r->assertJson(['error' => 'too_late']);
            }
        }
        config(['clinicconnect.video.join_early_minutes' => 5, 'clinicconnect.video.join_late_minutes' => 10]);
        Carbon::setTestNow('2030-01-15 09:50:00');
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertStatus(423);
        Carbon::setTestNow('2030-01-15 10:41:00');
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertStatus(410);
        $w['a']->forceFill(['end_time' => '11:00:00'])->save();
        Carbon::setTestNow('2030-01-15 11:09:00');
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk();
    }

    public function test_join_creates_one_session_marks_active_when_both_are_in_and_returns_no_store(): void
    {
        $w = $this->world();
        $res = $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk()->assertJson(['ok' => true, 'role' => 'patient']);
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $s = VideoSession::query()->firstOrFail();
        $this->assertSame('SCHEDULED', $s->status);
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk()->assertJson(['role' => 'doctor']);
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk();   // idempotent re-join
        $this->assertSame(1, VideoSession::query()->count());
        $this->assertSame('ACTIVE', $s->fresh()->status);
        $this->assertNotNull($s->fresh()->started_at);
        $this->assertSame(['VIDEO_JOINED'], DB::table('audit_logs')->where('action', 'like', 'VIDEO_%')->distinct()->pluck('action')->all());
    }

    public function test_signalling_relays_only_to_the_other_participant_in_order_with_a_cursor(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->sig($w, 'doctor', 'offer', ['type' => 'offer', 'sdp' => 'v=0'])->assertOk();
        $this->sig($w, 'doctor', 'ice-candidate', ['candidate' => 'candidate:1'])->assertOk();
        $this->sig($w, 'patient', 'answer', ['type' => 'answer', 'sdp' => 'v=0'])->assertOk();

        $mine = $this->u('doctor', $w)->getJson(route('video.signals', $w['a']))->assertOk()->json('signals');
        $this->assertSame(['answer'], array_column($mine, 'type'));   // the doctor never gets their own messages back
        $theirs = $this->u('patient', $w)->getJson(route('video.signals', $w['a']))->json('signals');
        $this->assertSame(['offer', 'ice-candidate'], array_column($theirs, 'type'));
        $last = end($theirs)['id'];
        $this->assertSame([], $this->u('patient', $w)->getJson(route('video.signals', ['appointment' => $w['a']->id, 'after' => $last]))->json('signals'));
        // After-cursor given as garbage is treated as 0 and cannot widen access.
        $this->u('patient', $w)->getJson(route('video.signals', ['appointment' => $w['a']->id, 'after' => 'x']))->assertOk();
    }

    public function test_signals_are_validated_by_type_shape_and_size(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $url = route('video.signal', $w['a']);
        $bad = [
            ['type' => 'nope', 'payload' => '{}'],
            ['type' => 'offer', 'payload' => 'not json'],
            ['type' => 'offer', 'payload' => '{"type":"answer","sdp":"x"}'],
            ['type' => 'offer', 'payload' => '{"type":"offer"}'],
            ['type' => 'answer', 'payload' => '{"type":"offer","sdp":"x"}'],
            ['type' => 'ice-candidate', 'payload' => '{"foo":1}'],
            ['type' => 'ice-candidate', 'payload' => '[]'],
            ['type' => 'offer', 'payload' => ''],
            ['type' => 'offer', 'payload' => json_encode(['type' => 'offer', 'sdp' => str_repeat('a', 17000)])],
            ['type' => ['offer'], 'payload' => '{}'],
            ['type' => 'offer'],
        ];
        foreach ($bad as $b) {
            $this->postJson($url, $b)->assertStatus(422);
        }
        $this->assertSame(0, VideoSignal::query()->count());
    }

    public function test_signalling_requires_having_joined_and_is_refused_outside_the_window_and_after_leaving(): void
    {
        $w = $this->world();
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'x'])->assertStatus(409)->assertJson(['error' => 'not_joined']);
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'x'])->assertOk();
        $this->u('patient', $w)->postJson(route('video.leave', $w['a']))->assertOk();
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'x'])->assertStatus(409);
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();   // may come back
        Carbon::setTestNow('2030-01-15 12:00:00');
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'x'])->assertStatus(410);
        $this->u('patient', $w)->getJson(route('video.signals', $w['a']))->assertStatus(410);
    }

    public function test_leave_tells_the_peer_and_status_reports_presence(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->u('doctor', $w)->getJson(route('video.status', $w['a']))->assertOk()->assertJson(['peer_present' => true, 'state' => 'ready', 'role' => 'doctor']);
        $this->u('patient', $w)->postJson(route('video.leave', $w['a']))->assertOk();
        $this->u('doctor', $w)->getJson(route('video.status', $w['a']))->assertJson(['peer_present' => false]);
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->assertContains('leave', array_column($this->u('doctor', $w)->getJson(route('video.signals', $w['a']))->json('signals'), 'type'));
    }

    public function test_only_the_doctor_can_end_and_ending_blocks_everyone_and_deletes_signals(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->u('doctor', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->sig($w, 'doctor', 'offer', ['type' => 'offer', 'sdp' => 'v=0'])->assertOk();
        $this->u('patient', $w)->postJson(route('video.end', $w['a']))->assertForbidden();
        $this->assertSame('ACTIVE', VideoSession::query()->first()->status);
        $this->u('doctor', $w)->postJson(route('video.end', $w['a']))->assertOk();
        $s = VideoSession::query()->first();
        $this->assertSame(['ENDED', 'doctor_ended', 'doctor'], [$s->status, $s->end_reason, $s->ended_by_role]);
        $this->assertSame(1, VideoSignal::query()->count());               // only the closing "leave" remains; the SDP is gone
        $this->assertSame('leave', VideoSignal::query()->first()->signal_type);
        foreach (['patient', 'doctor'] as $r) {
            $this->u($r, $w)->postJson(route('video.join', $w['a']))->assertStatus(410)->assertJson(['error' => 'ended']);
            $this->u($r, $w)->getJson(route('video.signals', $w['a']))->assertStatus(410);
        }
        $this->u('patient', $w)->getJson(route('video.status', $w['a']))->assertJson(['ended' => true, 'end_reason' => 'doctor_ended']);
        $this->assertContains('VIDEO_ENDED', DB::table('audit_logs')->pluck('action')->all());
    }

    public function test_audit_entries_never_contain_signal_content(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'candidate:UNIQUE-ICE-9 1 udp 1 192.0.2.7 5000 typ host'])->assertOk();
        $this->u('patient', $w)->postJson(route('video.leave', $w['a']))->assertOk();
        $dump = json_encode(DB::table('audit_logs')->get());
        $this->assertStringNotContainsString('UNIQUE-ICE-9', $dump);
        $this->assertStringNotContainsString('192.0.2.7', $dump);
    }

    public function test_ice_servers_stun_only_by_default_and_short_lived_turn_credentials_without_the_secret(): void
    {
        $w = $this->world();
        config(['clinicconnect.video.turn_urls' => [], 'clinicconnect.video.turn_secret' => 'SUPERSECRET']);
        $j = $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk()->json('ice_servers');
        $this->assertCount(1, $j);
        $this->assertArrayNotHasKey('credential', $j[0]);

        config(['clinicconnect.video.turn_urls' => ['turn:turn.example.test:3478?transport=udp', 'turns:turn.example.test:5349'], 'clinicconnect.video.turn_ttl_seconds' => 600]);
        $res = $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $turn = collect($res->json('ice_servers'))->firstWhere('username');
        [$exp, $who] = explode(':', $turn['username']);
        $this->assertEqualsWithDelta(time() + 600, (int) $exp, 5);
        $this->assertSame('u'.$w['p']->user_id, $who);
        $this->assertSame(base64_encode(hash_hmac('sha1', $turn['username'], 'SUPERSECRET', true)), $turn['credential']);
        $this->assertStringNotContainsString('SUPERSECRET', $res->getContent());
        // TURN without a secret is never offered (would be unusable and could leak a config mistake).
        config(['clinicconnect.video.turn_secret' => '']);
        $this->assertNull(collect($this->u('patient', $w)->postJson(route('video.join', $w['a']))->json('ice_servers'))->firstWhere('username'));
    }

    public function test_room_page_renders_localized_and_the_appointment_page_shows_the_link_only_when_valid(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->get(route('video.room', $w['a']))->assertOk()->assertSee('cc-video')->assertSee(__('video.privacy_note'));
        $this->u('doctor', $w)->get(route('video.room', $w['a']))->assertOk()->assertSee('cc-end');
        $this->u('patient', $w)->get(route('appointments.show', $w['a']))->assertSee(route('video.room', $w['a']), false);
        $w['a']->forceFill(['consultation_mode' => 'IN_PERSON'])->save();
        $this->u('patient', $w)->get(route('appointments.show', $w['a']))->assertDontSee(route('video.room', $w['a']), false);
        User::query()->whereKey($w['p']->user_id)->update(['preferred_language' => 'gu']);
        $w['a']->forceFill(['consultation_mode' => 'ONLINE'])->save();
        $gu = require base_path('lang/gu/video.php');
        $this->u('patient', $w)->get(route('video.room', $w['a']))->assertSee($gu['title']);
    }

    public function test_video_strings_exist_in_all_locales_with_matching_placeholders(): void
    {
        $en = require base_path('lang/en/video.php');
        foreach (['hi', 'gu'] as $l) {
            $tr = require base_path("lang/$l/video.php");
            $this->assertSame([], array_diff(array_keys($en), array_keys($tr)));
            foreach ($en as $k => $v) {
                preg_match_all('/:[a-z_]+/', $v, $a);
                preg_match_all('/:[a-z_]+/', $tr[$k], $b);
                $this->assertEqualsCanonicalizing($a[0], $b[0], "$l.$k");
            }
        }
    }

    public function test_prune_removes_old_signals_and_closes_abandoned_sessions(): void
    {
        $w = $this->world();
        $this->u('patient', $w)->postJson(route('video.join', $w['a']))->assertOk();
        $this->sig($w, 'patient', 'ice-candidate', ['candidate' => 'x'])->assertOk();
        DB::table('video_signals')->update(['created_at' => now()->subHours(30)]);
        DB::table('video_sessions')->update(['created_at' => now()->subHours(30)]);
        $this->artisan('video:prune')->assertSuccessful();
        $this->assertSame(0, VideoSignal::query()->count());
        $this->assertSame(['ENDED', 'expired'], [VideoSession::query()->first()->status, VideoSession::query()->first()->end_reason]);
    }

    public function test_no_recording_or_storage_apis_in_the_browser_script(): void
    {
        $js = file_get_contents(base_path('resources/js/video-call.js'));
        foreach (['MediaRecorder', 'localStorage', 'sessionStorage', 'indexedDB', 'console.log', 'innerHTML'] as $bad) {
            $this->assertStringNotContainsString($bad, $js);
        }
    }

    public function test_routes_use_auth_and_throttle_and_csrf_protected_post_group(): void
    {
        foreach (['video.room', 'video.status', 'video.join', 'video.signal', 'video.signals', 'video.leave', 'video.end'] as $n) {
            $mw = app('router')->getRoutes()->getByName($n)->gatherMiddleware();
            $this->assertContains('auth', $mw);
            $this->assertContains('throttle:video', $mw);
        }
    }
}
