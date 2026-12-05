<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationUserSetting;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class NotificationCentreTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Q::now());
    }

    private function note(int $userId, array $o = []): Notification
    {
        $n = new Notification;
        $n->forceFill($o + ['user_id' => $userId, 'type' => 'test', 'category' => 'appointment', 'priority' => 'normal', 'title' => 'Title '.Fixtures::next(), 'message' => 'Body', 'is_read' => 0, 'archived' => 0])->save();

        return $n->refresh();
    }

    public function test_a_user_sees_only_their_own_notifications_and_gets_404_for_anyone_elses(): void
    {
        $w = Q::world();
        $other = Fixtures::patient();
        $mine = $this->note($w['patient']->user_id, ['title' => 'Mine']);
        $theirs = $this->note($other->user_id, ['title' => 'Theirs']);
        $this->asPatient($w['patient'])->get(route('notifications.index'))->assertOk()->assertSee('Mine')->assertDontSee('Theirs');
        $this->asPatient($w['patient'])->get(route('notifications.show', $theirs->id))->assertNotFound();
        $this->asPatient($w['patient'])->post(route('notifications.read', $theirs->id))->assertNotFound();
        $this->asPatient($w['patient'])->post(route('notifications.archive', $theirs->id))->assertNotFound();
        $this->asPatient($w['patient'])->post(route('notifications.unread', $theirs->id))->assertNotFound();
        $this->assertSame(0, (int) $theirs->refresh()->is_read);
        $this->asPatient($w['patient'])->get(route('notifications.show', $mine->id))->assertOk();
    }

    public function test_opening_marks_read_and_read_unread_toggles_and_the_count_follows(): void
    {
        $w = Q::world();
        $n = $this->note($w['patient']->user_id);
        $this->note($w['patient']->user_id);
        $this->asPatient($w['patient'])->getJson(route('notifications.counts'))->assertOk()->assertJsonPath('unread', 2);
        $this->asPatient($w['patient'])->get(route('notifications.show', $n->id))->assertOk();
        $this->assertSame(1, (int) $n->refresh()->is_read);
        $this->assertNotNull($n->read_at);
        $this->asPatient($w['patient'])->post(route('notifications.unread', $n->id))->assertRedirect();
        $this->assertSame(0, (int) $n->refresh()->is_read);
        $this->assertNull($n->read_at);
        $this->asPatient($w['patient'])->getJson(route('notifications.counts'))->assertJsonPath('unread', 2);
    }

    public function test_mark_all_read_touches_only_the_signed_in_users_rows(): void
    {
        $w = Q::world();
        $other = Fixtures::patient();
        $this->note($w['patient']->user_id);
        $theirs = $this->note($other->user_id);
        $this->asPatient($w['patient'])->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, Notification::query()->where('user_id', $w['patient']->user_id)->where('is_read', 0)->count());
        $this->assertSame(0, (int) $theirs->refresh()->is_read);
    }

    public function test_archive_hides_it_from_the_active_list_but_not_from_the_archive(): void
    {
        $w = Q::world();
        $n = $this->note($w['patient']->user_id, ['title' => 'Old news']);
        $this->asPatient($w['patient'])->post(route('notifications.archive', $n->id))->assertRedirect();
        $this->asPatient($w['patient'])->get(route('notifications.index'))->assertDontSee('Old news');
        $this->asPatient($w['patient'])->get(route('notifications.index', ['state' => 'archived']))->assertSee('Old news');
        $this->asPatient($w['patient'])->getJson(route('notifications.counts'))->assertJsonPath('unread', 0);
    }

    public function test_filters_by_state_category_priority_and_search(): void
    {
        $w = Q::world();
        $u = $w['patient']->user_id;
        $this->note($u, ['title' => 'Alpha appointment', 'category' => 'appointment']);
        $this->note($u, ['title' => 'Bravo billing', 'category' => 'payment', 'priority' => 'high', 'is_read' => 1]);
        $this->note($u, ['title' => 'Charlie queue', 'category' => 'queue', 'priority' => 'urgent']);
        $get = fn (array $q) => $this->asPatient($w['patient'])->get(route('notifications.index', $q));
        $get(['category' => 'payment'])->assertSee('Bravo billing')->assertDontSee('Alpha appointment');
        $get(['state' => 'unread'])->assertSee('Alpha appointment')->assertDontSee('Bravo billing');
        $get(['state' => 'read'])->assertSee('Bravo billing')->assertDontSee('Charlie queue');
        $get(['priority' => 'urgent'])->assertSee('Charlie queue')->assertDontSee('Alpha appointment');
        $get(['q' => 'bravo'])->assertSee('Bravo billing')->assertDontSee('Charlie queue');
        $get(['q' => '%'])->assertOk()->assertDontSee('Alpha appointment');           // LIKE wildcards are literal
        $get(['category' => 'nonsense'])->assertSessionHasErrors('category');
    }

    public function test_the_list_is_paginated(): void
    {
        $w = Q::world();
        for ($i = 1; $i <= 20; $i++) {
            $this->note($w['patient']->user_id, ['title' => sprintf('Note %02d', $i)]);
        }
        $this->asPatient($w['patient'])->get(route('notifications.index'))->assertSee('Note 20')->assertDontSee('Note 01');
        $this->asPatient($w['patient'])->get(route('notifications.index', ['page' => 2]))->assertSee('Note 01')->assertDontSee('Note 20');
    }

    public function test_staff_see_only_notifications_of_the_clinic_they_are_working_in(): void
    {
        $w = Q::world();
        $w2 = Q::world();
        $this->note($w['rec']->user_id, ['title' => 'Own clinic', 'clinic_id' => $w['clinic']->id]);
        $this->note($w['rec']->user_id, ['title' => 'Elsewhere', 'clinic_id' => $w2['clinic']->id]);
        $this->note($w['rec']->user_id, ['title' => 'Platform wide', 'clinic_id' => null]);
        $this->asReceptionist($w['rec'])->get(route('notifications.index'))->assertSee('Own clinic')->assertSee('Platform wide')->assertDontSee('Elsewhere');
    }

    public function test_links_only_lead_to_records_the_viewer_may_open(): void
    {
        $w = Q::world();
        $mine = Q::appt($w, null, '09:00:00', '2030-01-15');
        $w2 = Q::world();
        $foreign = Q::appt($w2, null, '09:00:00', '2030-01-15');
        $a = $this->note($w['patient']->user_id, ['title' => 'Own appt', 'related_type' => 'appointment', 'related_id' => $mine->id]);
        $b = $this->note($w['patient']->user_id, ['title' => 'Crafted', 'related_type' => 'appointment', 'related_id' => $foreign->id]);
        $this->asPatient($w['patient'])->get(route('notifications.show', $a->id))->assertSee(route('appointments.show', $mine), false);
        $this->asPatient($w['patient'])->get(route('notifications.show', $b->id))->assertOk()->assertDontSee(route('appointments.show', $foreign), false);
        $this->asPatient($w['patient'])->get(route('appointments.show', $foreign))->assertStatus(403);
    }

    public function test_titles_and_messages_are_escaped(): void
    {
        $w = Q::world();
        $n = $this->note($w['patient']->user_id, ['title' => '<script>alert(1)</script>', 'message' => '<img src=x onerror=alert(2)>']);
        $this->asPatient($w['patient'])->get(route('notifications.index'))->assertDontSee('<script>alert(1)</script>', false);
        $this->asPatient($w['patient'])->get(route('notifications.show', $n->id))->assertDontSee('<img src=x', false)->assertSee('&lt;img', false);
    }

    public function test_the_bell_endpoint_returns_plain_json_for_the_signed_in_user_only(): void
    {
        $w = Q::world();
        $this->note($w['patient']->user_id, ['title' => 'For me']);
        $this->note(Fixtures::patient()->user_id, ['title' => 'Not for me']);
        $r = $this->asPatient($w['patient'])->getJson(route('notifications.counts'))->assertOk();
        $r->assertJsonPath('unread', 1)->assertJsonCount(1, 'items');
        $this->assertStringNotContainsString('Not for me', $r->getContent());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect();
        $this->getJson(route('notifications.counts'))->assertStatus(401);
    }

    public function test_every_role_can_open_the_centre(): void
    {
        $w = Q::world();
        $this->asPatient($w['patient'])->get(route('notifications.index'))->assertOk();
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('notifications.index'))->assertOk();
        $this->asReceptionist($w['rec'])->get(route('notifications.index'))->assertOk();
        $this->freshRequest(true);
        $this->actingAs(Fixtures::user('admin'))->get(route('notifications.index'))->assertOk();
    }

    // ---- preferences ---------------------------------------------------------------------------------------------

    public function test_saving_preferences_switches_categories_and_email_and_is_honoured_by_delivery(): void
    {
        $w = Q::world();
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['categories' => ['reminder', 'queue'], 'quiet_start' => '22:00', 'quiet_end' => '07:00', 'reminder_lead_hours' => 12])->assertRedirect(route('notifications.preferences'));
        $s = NotificationUserSetting::query()->where('user_id', $w['patient']->user_id)->firstOrFail();
        $this->assertSame(0, (int) $s->email_enabled);
        $this->assertSame(12, (int) $s->reminder_lead_hours);
        $this->assertTrue(NotificationPreference::query()->where('user_id', $w['patient']->user_id)->where('category', 'appointment')->where('enabled', 0)->exists());
        $r = app(NotificationDispatcher::class)->deliver(['user_id' => $w['patient']->user_id, 'clinic_id' => null, 'category' => 'appointment', 'type' => 't', 'title' => 'x', 'lines' => ['y'], 'subject' => ['t', 9]]);
        $this->assertSame(['in_app' => 'SKIPPED', 'email' => 'SKIPPED'], $r);
        $this->asPatient($w['patient'])->get(route('notifications.preferences'))->assertOk()->assertSee('22:00');
    }

    public function test_quiet_hours_need_both_ends_and_a_valid_lead_time(): void
    {
        $w = Q::world();
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['quiet_start' => '22:00'])->assertSessionHasErrors('quiet_end');
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['quiet_end' => '07:00'])->assertSessionHasErrors('quiet_start');
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['quiet_start' => '22:00', 'quiet_end' => '22:00'])->assertSessionHasErrors('quiet_end');
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['reminder_lead_hours' => 5])->assertSessionHasErrors('reminder_lead_hours');
        $this->asPatient($w['patient'])->put(route('notifications.preferences.update'), ['categories' => ['hacking']])->assertSessionHasErrors('categories.0');
    }

    public function test_only_patients_can_set_a_reminder_lead_time(): void
    {
        $w = Q::world();
        $this->asReceptionist($w['rec'])->put(route('notifications.preferences.update'), ['reminder_lead_hours' => 12])->assertRedirect();
        $this->assertNull(NotificationUserSetting::query()->where('user_id', $w['rec']->user_id)->value('reminder_lead_hours'));
    }
}
