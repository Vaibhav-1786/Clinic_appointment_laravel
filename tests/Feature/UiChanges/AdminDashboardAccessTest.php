<?php

namespace Tests\Feature\UiChanges;

use App\Models\AdminAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Admin dashboard: role boundary and the recent-alerts card (open alerts only, urgent first, no sensitive columns). MySQL needed. */
class AdminDashboardAccessTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    public function test_guests_go_to_login_and_other_roles_are_forbidden(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirectContains('/login');

        $clinic = Fixtures::clinic();
        $this->asPatient(Fixtures::patient())->get(route('admin.dashboard'))->assertForbidden();
        $this->asDoctor(Fixtures::doctor($clinic), $clinic)->get(route('admin.dashboard'))->assertForbidden();
        $this->asReceptionist(Fixtures::receptionist($clinic))->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_recent_alerts_list_only_open_alerts_urgent_first_without_description_or_action_url(): void
    {
        AdminAlert::create(['severity' => 'INFORMATION', 'alert_type' => 'T', 'title' => 'Info open', 'description' => 'HIDDEN-DESC-1', 'action_url' => 'https://hidden.example/1']);
        AdminAlert::create(['severity' => 'URGENT', 'alert_type' => 'T', 'title' => 'Urgent open', 'description' => 'HIDDEN-DESC-2']);
        $resolved = AdminAlert::create(['severity' => 'URGENT', 'alert_type' => 'T', 'title' => 'Urgent resolved']);
        $resolved->forceFill(['is_resolved' => true])->save();

        $res = $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard'));

        $res->assertOk()->assertSee('Urgent open')->assertSee('Info open')
            ->assertDontSee('Urgent resolved')->assertDontSee('HIDDEN-DESC-1')->assertDontSee('HIDDEN-DESC-2')->assertDontSee('hidden.example')
            ->assertSeeInOrder(['Urgent open', 'Info open'])
            ->assertViewHas('openAlerts', 2);
        $this->assertSame(['Urgent open', 'Info open'], $res->viewData('recentAlerts')->pluck('title')->all());
    }

    public function test_at_most_five_recent_alerts_are_loaded(): void
    {
        foreach (range(1, 8) as $i) {
            AdminAlert::create(['severity' => 'ATTENTION', 'alert_type' => 'T', 'title' => "Alert {$i}"]);
        }

        $res = $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard'));
        $this->assertCount(5, $res->viewData('recentAlerts'));
        $res->assertViewHas('openAlerts', 8);
    }

    public function test_the_chart_text_alternative_is_rendered_from_real_appointment_data(): void
    {
        $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard', ['range' => 'week']))
            ->assertOk()->assertSee(__('dashboard.no_data'));   // empty database: honest empty state, no fabricated bars
    }
}
