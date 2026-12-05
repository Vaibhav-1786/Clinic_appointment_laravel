<?php

namespace Tests\Feature\Cleanup;

use App\Models\BillingSetting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** The Campaign, Admin Performance, Healthcare Map, Admin Billing Settings and AI code is gone, and nothing points at it. */
class FeatureRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_removed_route_names_and_uris_no_longer_exist(): void
    {
        foreach (['admin.campaigns.index', 'admin.campaigns.show', 'admin.campaigns.approve', 'receptionist.campaigns.index', 'receptionist.campaigns.store', 'doctor.desk.campaigns.index',
            'admin.performance.index', 'admin.map.index', 'admin.billing.settings', 'admin.billing.settings.update', 'admin.billing.categories.store', 'admin.billing.categories.update'] as $name) {
            $this->assertFalse(Route::has($name), "route [{$name}] should be gone");
        }
        foreach (Route::getRoutes() as $r) {
            $this->assertDoesNotMatchRegularExpression('#campaign|performance|healthcare-map|billing/settings|tax-categories|openrouter|/ai(/|$)#i', $r->uri(), 'leftover route '.$r->uri());
        }
    }

    public function test_removed_classes_and_views_are_gone(): void
    {
        foreach (['App\Http\Controllers\Admin\CampaignController', 'App\Http\Controllers\Receptionist\CampaignController', 'App\Services\Campaigns\CampaignService', 'App\Models\NotificationCampaign',
            'App\Models\NotificationCampaignRecipient', 'App\Jobs\DispatchCampaignJob', 'App\Policies\NotificationCampaignPolicy', 'App\Http\Controllers\Admin\PerformanceController',
            'App\Services\Admin\PerformanceService', 'App\Models\DoctorPerformanceScore', 'App\Models\PerformanceWeightProfile', 'App\Models\AdminProductivitySetting',
            'App\Http\Controllers\Admin\HealthcareMapController', 'App\Services\Admin\HealthcareMapService', 'App\Http\Requests\Billing\SettingsRequest'] as $class) {
            $this->assertFalse(class_exists($class), "{$class} should be gone");
        }
        foreach (['admin.campaigns.index', 'receptionist.campaigns.index', '_campaign_detail', 'admin.performance.index', 'admin.map.index', 'billing.admin.settings'] as $view) {
            $this->assertFalse(view()->exists($view), "view {$view} should be gone");
        }
    }

    /** Every static route('name') / desk_route('x') used by a Blade view or PHP class must exist - no dead links after the removals. */
    public function test_every_literal_route_name_referenced_in_views_and_app_code_exists(): void
    {
        $missing = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $path = $f->getPathname();
            if (! preg_match('#/(resources/views|app)/.*\.php$#', $path)) {
                continue;
            }
            if (str_contains($path, '/vendor/') || str_contains($path, '/node_modules/') || str_contains($path, '/storage/')) {
                continue;
            }
            $src = file_get_contents($path);
            preg_match_all("#(?<![A-Za-z_>:])route\\(\\s*'([a-z0-9_.\\-]+)'#", $src, $m);
            foreach ($m[1] as $name) {
                if (! str_ends_with($name, '.') && ! Route::has($name)) {
                    $missing[] = str_replace(base_path().'/', '', $path)." -> {$name}";
                }
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_dashboard_and_sidebar_link_arrays_only_reference_existing_routes(): void
    {
        $missing = [];
        foreach (glob(resource_path('views/dashboards/*.blade.php')) as $file) {
            preg_match_all("#\\['([a-z]+(?:\\.[a-z0-9\\-]+)+)',\\s*'(?:nav|dashboard)\\.#", file_get_contents($file), $m);
            foreach ($m[1] as $name) {
                if (! Route::has($name)) {
                    $missing[] = basename($file)." -> {$name}";
                }
            }
        }
        preg_match_all("#route=\"([a-z0-9_.\\-]+)\"#", file_get_contents(resource_path('views/layouts/partials/sidebar.blade.php')), $m);
        foreach ($m[1] as $name) {
            if (! Route::has($name)) {
                $missing[] = "sidebar -> {$name}";
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_admin_and_receptionist_dashboards_have_no_removed_links(): void
    {
        $admin = $this->actingAs(Fixtures::user('admin'))->get(route('admin.dashboard'))->assertOk();
        foreach (['Campaigns', 'Performance', 'Healthcare map', 'Billing settings'] as $label) {
            $admin->assertDontSee($label);
        }
        $admin->assertSee(route('admin.analytics.index'), false);
    }

    public function test_no_ai_integration_remains_in_code_config_env_or_schedule(): void
    {
        $this->assertNull(config('ai'));
        $this->assertNull(config('services.openrouter'));
        $this->assertArrayNotHasKey('ai:prune', Artisan::all());
        foreach (array_keys(Artisan::all()) as $c) {
            $this->assertStringStartsNotWith('ai:', $c);
        }
        // Every scheduled artisan command must exist (a dangling "ai:prune" used to be scheduled).
        $known = array_keys(Artisan::all());
        foreach (app(Schedule::class)->events() as $e) {
            if (preg_match("#artisan'?\"? +'?([a-z0-9:\\-]+)#i", (string) $e->command, $m)) {
                $this->assertContains($m[1], $known, 'scheduled command does not exist: '.$m[1]);
            }
        }
        $needle = '#openrouter|OPENROUTER|AI_MAX_OUTPUT|AI_DAILY_LIMIT|ai_request_log|ai_admin_activity|\bLLM\b#';
        foreach (['.env.example', 'routes/console.php', 'routes/web.php', 'config/services.php', 'config/clinicconnect.php', 'composer.json', 'package.json'] as $f) {
            $this->assertDoesNotMatchRegularExpression($needle, file_get_contents(base_path($f)), "AI reference left in {$f}");
        }
        $composer = json_decode(file_get_contents(base_path('composer.json')), true);
        foreach (array_keys(($composer['require'] ?? []) + ($composer['require-dev'] ?? [])) as $pkg) {
            $this->assertDoesNotMatchRegularExpression('#openai|anthropic|gemini|langchain|llm|openrouter#i', $pkg);
        }
    }

    public function test_fresh_install_creates_none_of_the_retired_tables_but_keeps_shared_ones(): void
    {
        foreach (['ai_admin_activity_log', 'ai_request_log', 'notification_campaigns', 'notification_campaign_recipients', 'admin_productivity_settings', 'performance_weight_profiles', 'doctor_performance_scores'] as $t) {
            $this->assertFalse(Schema::hasTable($t), "{$t} must not be created on a fresh install");
        }
        foreach (['billing_settings', 'tax_categories', 'invoices', 'payments', 'sos_alerts', 'sos_alert_events', 'notifications', 'notification_deliveries', 'notification_preferences', 'clinics', 'doctors'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "{$t} is shared and must still exist");
        }
        $this->assertTrue(Schema::hasColumns('clinics', ['area_id', 'city_id', 'state_id']));   // clinic location data is untouched
        foreach (['004_create_admin_productivity_settings_table', '012_create_performance_weight_profiles_table', '025_create_ai_admin_activity_log_table', '036_create_doctor_performance_scores_table',
            '109_create_notification_campaigns', '122_create_ai_request_log_table'] as $m) {
            $this->assertFileExists(database_path("migrations/{$m}.php"), 'migration history file must remain');
            $this->assertDatabaseHas('migrations', ['migration' => $m]);
        }
    }

    public function test_billing_settings_ui_is_gone_but_stored_settings_and_defaults_still_drive_billing(): void
    {
        $clinic = Fixtures::clinic();
        $default = BillingSetting::forClinic($clinic->id);
        $this->assertFalse($default->gst_enabled);
        $this->assertEquals('10.00', $default->receptionist_discount_max_percent);
        $this->assertEquals('500.00', $default->receptionist_discount_max_amount);

        (new BillingSetting)->forceFill(['clinic_id' => $clinic->id, 'gst_enabled' => true, 'receptionist_discount_max_percent' => '25', 'receptionist_discount_max_amount' => '1200'])->save();
        $stored = BillingSetting::forClinic($clinic->id);
        $this->assertTrue($stored->gst_enabled);
        $this->assertEquals('25.00', $stored->receptionist_discount_max_percent);

        $this->actingAs(Fixtures::user('admin'))->get('/admin/billing/settings')->assertNotFound();
        $this->actingAs(Fixtures::user('admin'))->get(route('admin.billing.overview'))->assertOk()->assertDontSee('>Settings<', false);
    }
}
