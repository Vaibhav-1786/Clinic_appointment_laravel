<?php

namespace Tests\Feature\UiChanges;

use App\Models\AdminAlert;
use App\Models\DoctorApplication;
use App\Models\User;
use Tests\TestCase;

/** Admin dashboard markup from the real Blade view with in-memory models (no database, no HTTP). */
class AdminDashboardViewTest extends TestCase
{
    private function render(array $over = [], string $locale = 'en'): string
    {
        app()->setLocale($locale);
        $user = (new User)->forceFill(['id' => 1, 'email' => 'root@example.test', 'role' => 'admin', 'theme_preference' => 'light']);
        $this->actingAs($user);

        $buckets = [];
        foreach (range(1, 7) as $d) {
            $buckets[] = ['label' => (string) $d, 'count' => [0, 2, 5, 0, 1, 0, 3][$d - 1]];
        }
        $data = $over + [
            'range' => 'week', 'overview' => ['buckets' => $buckets, 'total' => 11, 'max' => 5], 'adminName' => 'root',
            'usersByRole' => collect(['patient' => 5, 'doctor' => 2]), 'clinics' => 3, 'pendingApplications' => 1,
            'recentApplications' => collect(), 'openAlerts' => 0, 'appointmentsToday' => 6, 'recentAlerts' => collect(),
        ];

        return view('dashboards.admin', $data)->render();
    }

    private function alert(int $id, string $severity, string $title): AdminAlert
    {
        return (new AdminAlert)->forceFill(['id' => $id, 'severity' => $severity, 'title' => $title, 'created_at' => '2026-03-05 10:00:00']);
    }

    public function test_hero_eight_kpis_and_every_admin_destination_stay_linked(): void
    {
        $html = $this->render();
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertSame(8, substr_count($html, 'class="cc-kpi-value"'));
        foreach (['admin.doctors.create', 'admin.applications.index', 'admin.billing.overview', 'admin.clinics.index', 'admin.alerts.index', 'admin.staff.index',
            'admin.documents.index', 'admin.medicines.index', 'admin.analytics.index',
            'admin.audit.index', 'account.security', 'admin.dashboard'] as $r) {
            $this->assertStringContainsString(route($r), $html, $r);
        }
    }

    public function test_chart_keeps_its_figure_and_adds_a_text_alternative_with_the_same_counts(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('<figure class="cc-bars"', $html);
        $this->assertStringContainsString('class="cc-chart-data"', $html);
        $this->assertStringContainsString(__('dashboard.chart_as_table'), $html);
        $this->assertSame(7, preg_match_all('#<tr><td>\d</td><td>\d</td></tr>#', $html), 'one table row per bucket');
        $this->assertStringContainsString('<tr><td>3</td><td>5</td></tr>', $html);
        $this->assertStringNotContainsString('<script', preg_replace('#<script[^>]*nonce[^>]*>.*?</script>#s', '', $html) ?? '');
    }

    public function test_no_data_range_shows_the_empty_state_and_no_chart_or_table(): void
    {
        $html = $this->render(['overview' => ['buckets' => [['label' => '1', 'count' => 0]], 'total' => 0, 'max' => 1]]);
        $this->assertStringContainsString(__('dashboard.no_data'), $html);
        $this->assertStringNotContainsString('<figure class="cc-bars"', $html);
        $this->assertStringNotContainsString('cc-chart-data', $html);
    }

    public function test_range_form_keeps_its_select_and_autosubmit_hook(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('action="'.route('admin.dashboard').'"', $html);
        $this->assertStringContainsString('name="range"', $html);
        $this->assertStringContainsString('data-autosubmit', $html);
        preg_match('#<select id="range".*?</select>#s', $html, $m);
        $this->assertSame(1, substr_count($m[0], ' selected'), 'exactly one range is selected');
        $this->assertSame(3, substr_count($m[0], '<option'));
    }

    public function test_recent_alerts_show_title_severity_and_never_a_description(): void
    {
        $a = $this->alert(11, 'URGENT', 'Disk almost full');
        $a->forceFill(['description' => 'SECRET-DETAIL', 'action_url' => 'http://secret.example/x']);
        $html = $this->render(['openAlerts' => 2, 'recentAlerts' => collect([$a, $this->alert(12, 'INFORMATION', 'Nightly job done')])]);

        $this->assertStringContainsString('Disk almost full', $html);
        $this->assertStringContainsString('Urgent', $html);
        $this->assertStringNotContainsString('SECRET-DETAIL', $html);
        $this->assertStringNotContainsString('secret.example', $html);
        $this->assertStringContainsString('cc-card-count cc-card-count--warn">2<', $html);
        $this->assertStringNotContainsString(__('dashboard.no_open_alerts'), $html);
        $this->assertStringContainsString(__('dashboard.no_open_alerts'), $this->render());
    }

    public function test_applications_titles_are_escaped_and_hi_gu_render_without_raw_keys(): void
    {
        $app = (new DoctorApplication)->forceFill(['id' => 3, 'full_name' => '<b>Evil</b>', 'clinic_name' => 'Pending Hospital', 'status' => 'PENDING', 'created_at' => '2026-03-01 09:00:00']);
        $html = $this->render(['recentApplications' => collect([$app]), 'pendingApplications' => 1]);
        $this->assertStringNotContainsString('<b>Evil</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Evil&lt;/b&gt;', $html);

        foreach (['hi', 'gu'] as $loc) {
            $out = $this->render(['recentAlerts' => collect([$this->alert(1, 'URGENT', 'T')])], $loc);
            $this->assertDoesNotMatchRegularExpression('/\bdashboard\.[a-z_]+\b/', strip_tags($out), "{$loc}: raw translation key");
        }
        app()->setLocale('en');
    }

    public function test_new_admin_keys_exist_in_en_hi_gu_and_differ_per_language(): void
    {
        foreach (['recent_alerts', 'no_open_alerts', 'chart_as_table', 'col_period', 'col_appointments'] as $k) {
            $en = require lang_path('en/dashboard.php');
            $hi = require lang_path('hi/dashboard.php');
            $gu = require lang_path('gu/dashboard.php');
            $this->assertArrayHasKey($k, $en);
            $this->assertArrayHasKey($k, $hi);
            $this->assertArrayHasKey($k, $gu);
            $this->assertNotSame($en[$k], $hi[$k]);
            $this->assertNotSame($en[$k], $gu[$k]);
        }
    }
}
