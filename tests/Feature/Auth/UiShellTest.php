<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * UI refresh guarantees: one shared login template for all four portals, one shell per role family
 * (top bar vs. admin sidebar), exactly one <h1> per page, and the new nav only links to real routes.
 */
class UiShellTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function classSet(string $html): array
    {
        $start = strpos($html, 'class="cc-auth-wrap"');
        $this->assertNotFalse($start, 'login page must use the shared cc-auth-wrap template');
        $region = substr($html, $start);
        preg_match_all('/class="([^"]+)"/', $region, $m);
        $set = [];
        foreach ($m[1] as $value) {
            foreach (preg_split('/\s+/', trim($value)) as $c) {
                // the per-role icon glyph (bi-*) is the one intended contextual difference
                if (! str_starts_with($c, 'bi-')) {
                    $set[$c] = true;
                }
            }
        }
        ksort($set);

        return array_keys($set);
    }

    public function test_all_four_login_pages_use_the_same_template_and_cta(): void
    {
        $sets = [];
        foreach (['patient', 'doctor', 'receptionist', 'admin'] as $role) {
            $r = $this->get(route('login.show', $role))->assertOk();
            $html = $r->getContent();
            $this->assertStringContainsString('class="card cc-auth-card mx-auto"', $html, "$role: shared card");
            $this->assertStringContainsString('class="btn btn-primary w-100"', $html, "$role: shared CTA button");
            $this->assertStringContainsString('cc-area-login', $html, "$role: shared page background");
            $this->assertStringNotContainsString('cc-auth-roles', $html, "$role: no other-login-types links");
            $this->assertSame(1, substr_count($html, '<h1'), "$role: one h1");
            $sets[$role] = $this->classSet($html);
        }
        // Doctor and receptionist have the same field set, so their markup classes must match exactly.
        $this->assertSame($sets['doctor'], $sets['receptionist']);
        // The admin (email) form is a subset of the patient form (which only adds the optional city select).
        $this->assertSame([], array_diff($sets['admin'], $sets['patient']));
    }

    public function test_role_selection_page_is_gone_and_login_pages_have_no_role_links_and_work_only_by_url(): void
    {
        $this->get(route('login'))->assertRedirect(route('login.show', 'patient'));
        foreach (['patient', 'doctor', 'receptionist', 'admin'] as $role) {
            $html = $this->get(route('login.show', $role))->assertOk()->getContent();
            $this->assertStringNotContainsString('cc-hub-card', $html);
            $this->assertStringNotContainsString('cc-login-menu', $html);
            $this->assertStringNotContainsString('cc-auth-roles', $html);
        }
    }

    public function test_home_page_makes_no_unverifiable_compliance_or_review_claims(): void
    {
        $html = strtolower($this->get('/')->assertOk()->getContent());
        foreach (['hipaa', 'gdpr', 'reviews', '2478'] as $claim) {
            $this->assertStringNotContainsString($claim, $html);
        }
    }

    public function test_every_role_gets_the_vertical_sidebar_shell_with_one_h1(): void
    {
        $clinic = Fixtures::clinic();
        $patient = Fixtures::patient();
        $doctor = Fixtures::doctor($clinic);
        $rec = Fixtures::receptionist($clinic);

        foreach ([
            ['patient', fn () => $this->asPatient($patient)->get(route('patient.dashboard'))],
            ['doctor', fn () => $this->asDoctor($doctor, $clinic)->get(route('doctor.dashboard'))],
            ['receptionist', fn () => $this->asReceptionist($rec)->get(route('receptionist.dashboard'))],
        ] as [$role, $call]) {
            $html = $call()->assertOk()->getContent();
            $this->assertStringContainsString('id="ccSidebar"', $html, "$role sidebar");
            $this->assertStringNotContainsString('cc-topbar', $html, "$role must not use the horizontal nav");
            $this->assertStringContainsString("cc-area-$role", $html, "$role area class");
            $this->assertStringContainsString('data-bell', $html);
            $this->assertStringContainsString('data-theme-choice="dark"', $html);
            $this->assertSame(1, substr_count($html, '<h1'), "$role: exactly one h1");
        }
    }

    public function test_admin_gets_the_sidebar_shell_and_every_admin_area_is_reachable_from_it(): void
    {
        $admin = Fixtures::user('admin');
        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('id="ccSidebar"', $html);
        $this->assertStringContainsString('cc-area-admin', $html);
        $this->assertStringNotContainsString('cc-topbar', $html);
        $this->assertSame(1, substr_count($html, '<h1'), 'admin dashboard: exactly one h1');
        foreach (['admin.billing.overview', 'admin.billing.invoices', 'admin.billing.approvals', 'admin.billing.events',
            'admin.applications.index', 'admin.clinics.index', 'admin.staff.index', 'admin.medicines.index', 'admin.documents.index',
            'admin.analytics.index',
            'admin.alerts.index', 'admin.audit.index', 'account.security'] as $name) {
            $this->assertStringContainsString('href="'.route($name).'"', $html, "sidebar must link $name");
        }
        // an inner admin page keeps the same shell and still has a single h1 (its own)
        $inner = $this->actingAs($admin)->get(route('admin.staff.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="ccSidebar"', $inner);
        $this->assertSame(1, substr_count($inner, '<h1'));
    }

    public function test_receptionist_dashboard_shows_the_clinic_waitlist_size(): void
    {
        $clinic = Fixtures::clinic();
        $rec = Fixtures::receptionist($clinic);
        $this->asReceptionist($rec)->get(route('receptionist.dashboard'))->assertOk()->assertSee(__('dashboard.waitlist_size'));
    }
}
