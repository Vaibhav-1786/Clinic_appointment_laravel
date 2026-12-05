<?php

namespace Tests\Feature\OpdQueue;

use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationPreference;
use App\Models\NotificationUserSetting;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\Support\QueueFixtures as Q;
use Tests\TestCase;

class NotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private NotificationDispatcher $d;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Q::now('04:00'));
        $this->d = app(NotificationDispatcher::class);
    }

    private function spec(int $userId, array $o = []): array
    {
        return $o + ['user_id' => $userId, 'clinic_id' => null, 'category' => 'appointment', 'type' => 'test_message', 'title' => 'Hello', 'lines' => ['Line one'], 'subject' => ['test', 1]];
    }

    private function settings(int $userId, array $a): void
    {
        $s = new NotificationUserSetting;
        $s->forceFill(['user_id' => $userId] + $a + ['email_enabled' => 1])->save();
    }

    /** A mail server that refuses every connection: the transport really fails. */
    private function brokenMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2]]);
        app('mail.manager')->purge('smtp');
    }

    public function test_in_app_delivery_creates_the_notification_and_the_email_is_accepted_by_the_transport(): void
    {
        $u = Fixtures::user('patient');
        $r = $this->d->deliver($this->spec($u->id, ['related' => ['appointment', 5]]));
        $this->assertSame(['in_app' => 'SENT', 'email' => 'SENT'], $r);
        $n = Notification::query()->where('user_id', $u->id)->firstOrFail();
        $this->assertSame(['appointment', 5], [$n->related_type, (int) $n->related_id]);
        $this->assertGreaterThanOrEqual(2, NotificationDeliveryAttempt::query()->where('outcome', 'SENT')->count(), 'every try is logged');
    }

    public function test_with_the_mail_queue_faked_an_email_is_only_QUEUED_never_claimed_as_sent(): void
    {
        Mail::fake();
        $u = Fixtures::user('patient');
        $r = $this->d->deliver($this->spec($u->id));
        $this->assertSame('QUEUED', $r['email']);
        $this->assertSame('QUEUED', NotificationDelivery::query()->where('channel', 'email')->value('status'));
        $this->assertNull(NotificationDelivery::query()->where('channel', 'email')->value('sent_at'));
    }

    public function test_the_same_subject_and_channel_is_delivered_only_once(): void
    {
        $u = Fixtures::user('patient');
        $this->d->deliver($this->spec($u->id));
        $again = $this->d->deliver($this->spec($u->id));
        $this->assertSame(['in_app' => 'DUPLICATE', 'email' => 'DUPLICATE'], $again);
        $this->assertSame(1, Notification::query()->where('user_id', $u->id)->count());
        $this->assertSame(2, NotificationDelivery::query()->where('user_id', $u->id)->count());
    }

    public function test_switched_off_category_and_email_are_skipped_with_a_visible_reason(): void
    {
        $u = Fixtures::user('patient');
        $p = new NotificationPreference;
        $p->forceFill(['user_id' => $u->id, 'category' => 'appointment', 'enabled' => 0])->save();
        $r = $this->d->deliver($this->spec($u->id));
        $this->assertSame(['in_app' => 'SKIPPED', 'email' => 'SKIPPED'], $r);
        $this->assertSame(0, Notification::query()->where('user_id', $u->id)->count());
        $this->assertStringContainsString('preferences', (string) NotificationDelivery::query()->where('user_id', $u->id)->value('skip_reason'));

        $v = Fixtures::user('patient');
        $this->settings($v->id, ['email_enabled' => 0]);
        $r2 = $this->d->deliver($this->spec($v->id, ['subject' => ['test', 2]]));
        $this->assertSame(['in_app' => 'SENT', 'email' => 'SKIPPED'], $r2);
    }

    public function test_quiet_hours_hold_back_email_only_and_release_it_afterwards(): void
    {
        $u = Fixtures::user('patient');
        $this->settings($u->id, ['quiet_start' => '02:00:00', 'quiet_end' => '06:00:00']);
        $r = $this->d->deliver($this->spec($u->id));
        $this->assertSame('SENT', $r['in_app'], 'in-app messages are not delayed');
        $this->assertSame('PENDING', $r['email']);
        $this->assertSame(0, $this->d->processDue());
        $this->travelTo(Q::now('06:05'));
        $this->assertSame(1, $this->d->processDue());
        $this->assertSame('SENT', NotificationDelivery::query()->where('channel', 'email')->value('status'));
    }

    public function test_quiet_hours_that_cross_midnight_work(): void
    {
        $this->assertTrue(\App\Services\Notifications\QuietHours::isQuiet('22:00', '07:00', Q::now('23:30')));
        $this->assertTrue(\App\Services\Notifications\QuietHours::isQuiet('22:00', '07:00', Q::now('03:00')));
        $this->assertFalse(\App\Services\Notifications\QuietHours::isQuiet('22:00', '07:00', Q::now('12:00')));
        $this->assertFalse(\App\Services\Notifications\QuietHours::isQuiet(null, null, Q::now('12:00')));
    }

    public function test_a_real_transport_failure_is_recorded_as_FAILED_with_a_scrubbed_error_and_a_retry_time(): void
    {
        $this->brokenMail();
        $u = Fixtures::user('patient');
        $r = $this->d->deliver($this->spec($u->id));
        $this->assertSame('FAILED', $r['email']);
        $row = NotificationDelivery::query()->where('channel', 'email')->firstOrFail();
        $this->assertSame('FAILED', $row->status);
        $this->assertNotNull($row->next_attempt_at, 'a retry is scheduled');
        $this->assertStringNotContainsString($u->email, (string) $row->last_error, 'addresses are scrubbed from stored errors');
        $this->assertTrue(Notification::query()->where('user_id', $u->id)->exists(), 'the in-app copy is unaffected by the e-mail failure');
        $this->assertTrue(NotificationDeliveryAttempt::query()->where('delivery_id', $row->id)->where('outcome', 'FAILED')->exists());
    }

    public function test_failed_emails_are_retried_with_backoff_and_stop_after_the_maximum(): void
    {
        $this->brokenMail();
        $u = Fixtures::user('patient');
        $this->d->deliver($this->spec($u->id));
        $row = NotificationDelivery::query()->where('channel', 'email')->firstOrFail();
        $this->assertSame(0, $this->d->processDue(), 'not before the back-off has passed');
        for ($i = 0; $i < 5; $i++) {
            $this->travelTo(now()->addHours(3));
            $this->d->processDue();
        }
        $row->refresh();
        $this->assertSame('FAILED', $row->status);
        $this->assertSame((int) $row->max_attempts, (int) $row->attempts);
        $this->assertNull($row->next_attempt_at, 'no endless retries');
    }

    public function test_manual_retry_rearms_a_failed_delivery_and_it_then_succeeds(): void
    {
        $this->brokenMail();
        $u = Fixtures::user('patient');
        $this->d->deliver($this->spec($u->id));
        config(['mail.default' => 'array']);
        app('mail.manager')->purge('array');
        $this->assertSame(1, $this->d->retryFailed('test', [1]));
        $this->assertSame(1, $this->d->processDue());
        $this->assertSame('SENT', NotificationDelivery::query()->where('channel', 'email')->value('status'));
    }

    public function test_the_daily_reminder_cap_stops_more_than_the_limit_per_patient(): void
    {
        config(['clinicconnect.reminders.max_per_user_per_day' => 2]);
        $u = Fixtures::user('patient');
        $out = [];
        foreach ([1, 2, 3] as $i) {
            $out[] = $this->d->deliver($this->spec($u->id, ['type' => 'appointment_reminder', 'subject' => ['test', $i], 'cap' => true]))['in_app'];
        }
        $this->assertSame(['SENT', 'SENT', 'SKIPPED'], $out);
    }

    public function test_inactive_users_are_never_notified(): void
    {
        $u = Fixtures::user('patient');
        $u->forceFill(['is_active' => 0])->save();
        $this->assertSame(['in_app' => 'SKIPPED', 'email' => 'SKIPPED'], $this->d->deliver($this->spec($u->id)));
        $this->assertSame(0, NotificationDelivery::query()->count());
    }

    public function test_the_combined_status_prefers_the_most_hopeful_honest_state(): void
    {
        $this->assertSame('SENT', NotificationDispatcher::combine(['SENT', 'FAILED']));
        $this->assertSame('QUEUED', NotificationDispatcher::combine(['FAILED', 'QUEUED']));
        $this->assertSame('QUEUED', NotificationDispatcher::combine(['PENDING', 'SKIPPED']));
        $this->assertSame('FAILED', NotificationDispatcher::combine(['FAILED', 'SKIPPED']));
        $this->assertSame('SKIPPED', NotificationDispatcher::combine(['SKIPPED']));
    }

    public function test_processing_command_runs_and_is_safe_to_repeat(): void
    {
        $u = Fixtures::user('patient');
        $this->settings($u->id, ['quiet_start' => '02:00:00', 'quiet_end' => '06:00:00']);
        $this->d->deliver($this->spec($u->id));
        $this->travelTo(Q::now('06:30'));
        $this->artisan('notifications:process')->assertSuccessful();
        $this->artisan('notifications:process')->assertSuccessful();
        $this->assertSame(1, NotificationDeliveryAttempt::query()->where('outcome', 'QUEUED')->count());
        $this->assertSame('SENT', NotificationDelivery::query()->where('channel', 'email')->value('status'));
    }
}
