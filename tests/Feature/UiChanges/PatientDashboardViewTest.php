<?php

namespace Tests\Feature\UiChanges;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Patient dashboard markup, rendered from the real Blade view with in-memory models (no database, no HTTP).
 * Ownership and authorization are covered separately in PatientDashboardAccessTest, which needs MySQL.
 */
class PatientDashboardViewTest extends TestCase
{
    private function appt(int $id, string $date, string $time, string $status, string $mode, string $doctor, string $clinic = 'Sunrise Clinic'): Appointment
    {
        $a = (new Appointment)->forceFill(['id' => $id, 'appointment_date' => $date, 'appointment_time' => $time, 'status' => $status, 'consultation_mode' => $mode]);
        $a->setRelation('doctor', (new Doctor)->forceFill(['id' => $id, 'full_name' => $doctor]));
        $a->setRelation('clinic', (new Clinic)->forceFill(['id' => 1, 'name' => $clinic]));

        return $a;
    }

    private function clinic(int $id, string $name, array $attrs = []): Clinic
    {
        return tap((new Clinic)->forceFill(['id' => $id, 'name' => $name] + $attrs), fn ($c) => $c->setRelation('publicDoctors', collect()));
    }

    /** Render the dashboard with sensible defaults; $over replaces any controller variable. */
    private function render(array $over = [], string $locale = 'en'): string
    {
        app()->setLocale($locale);
        $patient = (new Patient)->forceFill(['id' => 5, 'full_name' => 'Asha Patel', 'patient_code' => 'PAT-5', 'blood_group' => 'B+', 'allergies' => null]);
        $user = (new User)->forceFill(['id' => 77, 'email' => 'p@example.test', 'role' => 'patient', 'theme_preference' => 'light']);
        $user->setRelation('patient', $patient);
        $this->actingAs($user);

        $data = $over + [
            'patient' => $patient, 'upcoming' => 0, 'nearby' => collect(), 'nextAppointments' => collect(), 'pendingRequests' => 0,
            'recentPrescriptions' => collect(), 'recentVisits' => collect(), 'unreadNotifications' => 0,
        ];

        return view('dashboards.patient', $data)->render();
    }

    private function twoVisits(): \Illuminate\Support\Collection
    {
        $d = Carbon::now()->addDays(2)->toDateString();

        return collect([
            $this->appt(901, $d, '09:30:00', 'CONFIRMED', 'ONLINE', 'Dr First'),
            $this->appt(902, Carbon::now()->addDays(5)->toDateString(), '11:00:00', 'CONFIRMED', 'IN_PERSON', 'Dr Second'),
        ]);
    }

    public function test_kpis_are_three_real_counts_and_none_displays_the_word_open(): void
    {
        $html = $this->render(['upcoming' => 3, 'pendingRequests' => 2, 'unreadNotifications' => 7]);

        $this->assertSame(3, substr_count($html, 'class="cc-kpi-value"'));
        $this->assertDoesNotMatchRegularExpression('/cc-kpi-value">\s*Open\s*</', $html);
        foreach (['>3<', '>2<', '>7<'] as $v) {
            $this->assertStringContainsString('cc-kpi-value">'.trim($v, '<>').'</span>', $html);
        }
        $this->assertStringContainsString('cc-kpi-row--3', $html, '3 KPIs use the 3-column row');
        $this->assertStringNotContainsString('cc-kpi-row--6', $html);
    }

    public function test_my_token_and_health_records_are_action_tiles_with_the_same_destinations(): void
    {
        $html = $this->render();

        $this->assertSame(2, substr_count($html, 'class="cc-action"'));
        $this->assertStringContainsString('<a href="'.route('patient.queue').'" class="cc-action">', $html);
        $this->assertStringContainsString('<a href="'.route('patient.records.index').'" class="cc-action">', $html);
        $this->assertStringContainsString(__('nav.my_token'), $html);
        $this->assertStringContainsString(__('nav.health_records'), $html);
    }

    public function test_soonest_visit_gets_the_next_appointment_panel_and_the_rest_stay_in_the_table(): void
    {
        $html = $this->render(['nextAppointments' => $this->twoVisits(), 'upcoming' => 2]);

        $this->assertStringContainsString('class="cc-next"', $html);
        $this->assertStringContainsString(__('dashboard.next_appointment'), $html);
        $this->assertStringContainsString(__('dashboard.also_coming_up'), $html);
        // both visits remain reachable, nothing is dropped
        $this->assertStringContainsString(route('appointments.show', 901), $html);
        $this->assertStringContainsString(route('appointments.show', 902), $html);
        // order: panel (Dr First) before the table (Dr Second)
        $this->assertLessThan(strpos($html, 'Dr Second'), strpos($html, 'Dr First'));
        $this->assertSame(1, substr_count($html, 'class="cc-next"'));
        $this->assertSame(1, substr_count($html, '<tbody>'), 'only the later visit is in the table');
    }

    public function test_a_single_visit_has_no_secondary_table(): void
    {
        $html = $this->render(['nextAppointments' => $this->twoVisits()->take(1)]);

        $this->assertStringContainsString('class="cc-next"', $html);
        $this->assertStringNotContainsString(__('dashboard.also_coming_up'), $html);
        $this->assertStringNotContainsString('<tbody>', $html);
    }

    public function test_no_upcoming_visits_shows_the_empty_state_with_the_booking_link(): void
    {
        $html = $this->render();

        $this->assertStringNotContainsString('class="cc-next"', $html);
        $this->assertStringContainsString(__('dashboard.no_upcoming'), $html);
        // Stage 3b: the link became a button; destination and label are unchanged (button markup is asserted in its own test)
        $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(route('patient.appointments.create'), '#').'"[^>]*>.*?'.preg_quote(__('dashboard.book_appt'), '#').'</a>#s', $html);
    }

    public function test_join_video_appears_only_for_open_online_visits(): void
    {
        $online = $this->render(['nextAppointments' => $this->twoVisits()]);
        $this->assertStringContainsString(route('video.room', 901), $online);          // online + CONFIRMED (panel)
        $this->assertStringNotContainsString(route('video.room', 902), $online);       // in-person: never

        $inPerson = $this->render(['nextAppointments' => $this->twoVisits()->reverse()->values()]);
        $this->assertStringNotContainsString('video.room', $inPerson.'');               // raw key never leaks
        $this->assertStringContainsString(route('video.room', 901), $inPerson);          // the online one, now in the table
        $this->assertStringContainsString(__('dashboard.in_person_visit'), $inPerson);
    }

    public function test_online_visit_with_a_closed_status_has_no_join_button(): void
    {
        $done = collect([$this->appt(903, Carbon::now()->addDay()->toDateString(), '09:00:00', 'COMPLETED', 'ONLINE', 'Dr Done')]);

        $this->assertStringNotContainsString(route('video.room', 903), $this->render(['nextAppointments' => $done]));
    }

    public function test_clinic_location_line_uses_area_city_state_then_the_address_then_nothing(): void
    {
        $withPlace = $this->clinic(11, 'Place Clinic', ['area_name' => 'Navrangpura', 'address' => '1 Long Road']);
        $addressOnly = $this->clinic(12, 'Address Clinic', ['address' => '12 Station Road']);
        $nothing = $this->clinic(13, 'Bare Clinic');
        $html = $this->render(['nearby' => collect([$withPlace, $addressOnly, $nothing])]);

        $this->assertStringContainsString('Navrangpura', $html);
        $this->assertStringContainsString('1 Long Road', $html);                         // address still shown beside a known place
        $this->assertStringContainsString('12 Station Road', $html);                     // fallback
        $this->assertStringContainsString('Bare Clinic', $html);                         // row still present
        $this->assertDoesNotMatchRegularExpression('#<i class="bi bi-geo-alt" aria-hidden="true"></i>\s*</span>#', $html, 'no empty location line');
        // 'Bare Clinic' row has no location meta at all
        $row = substr($html, strpos($html, 'Bare Clinic'), 700);
        $this->assertStringNotContainsString('bi-geo-alt', substr($row, 0, strpos($row, 'doctor') ?: 700));
        // every clinic keeps its details link
        foreach ([11, 12, 13] as $id) {
            $this->assertStringContainsString(route('clinics.show', $id), $html);
        }
    }

    public function test_every_existing_destination_is_still_linked(): void
    {
        $html = $this->render(['nextAppointments' => $this->twoVisits(), 'nearby' => collect([$this->clinic(11, 'C')])]);

        $routes = ['patient.appointments.create', 'patient.appointments.index', 'notifications.index', 'patient.queue', 'patient.records.index',
            'patient.profile.show', 'clinics.index', 'patient.timeline', 'patient.consents.index', 'patient.second-opinions.index',
            'patient.voice.index', 'patient.insurance-docs.index', 'patient.sos.index'];
        foreach ($routes as $r) {
            $this->assertStringContainsString('href="'.route($r).'"', $html, $r);
        }
        $this->assertStringContainsString('href="'.route('patient.appointments.index', ['tab' => 'requests']).'"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_patient_information_card_is_never_animated_and_keeps_its_fields(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression('/<section class="cc-card cc-no-motion"[^>]*aria-labelledby="h-info"/', $html);
        $this->assertStringContainsString('PAT-5', $html);
        $this->assertStringContainsString('B+', $html);
        $this->assertStringContainsString(__('dashboard.not_recorded'), $html);        // allergies null: honest empty value, nothing invented
    }

    public function test_names_from_the_database_are_escaped(): void
    {
        $a = $this->appt(904, Carbon::now()->addDay()->toDateString(), '09:00:00', 'CONFIRMED', 'IN_PERSON', '<script>alert(1)</script>', '<b>Clinic</b>');
        $html = $this->render(['nextAppointments' => collect([$a])]);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;Clinic&lt;/b&gt;', $html);
    }

    public function test_new_text_exists_in_english_hindi_and_gujarati(): void
    {
        foreach (['next_appointment', 'in_person_visit', 'also_coming_up'] as $k) {
            $en = Lang::get("dashboard.$k", [], 'en');
            $this->assertNotSame("dashboard.$k", $en);
            foreach (['hi', 'gu'] as $loc) {
                $t = Lang::get("dashboard.$k", [], $loc);
                $this->assertNotSame("dashboard.$k", $t, "$loc/$k missing");
                $this->assertNotSame($en, $t, "$loc/$k not translated");
            }
        }
    }

    public function test_renders_in_hindi_and_gujarati_without_raw_translation_keys(): void
    {
        foreach (['hi', 'gu'] as $loc) {
            $html = $this->render(['nextAppointments' => $this->twoVisits()], $loc);
            $this->assertStringContainsString(Lang::get('dashboard.next_appointment', [], $loc), $html);
            $this->assertDoesNotMatchRegularExpression('/\b(dashboard|nav|common|video|clinics)\.[a-z_]+\b(?![\/\-.]*[a-z])/', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)), "$loc: raw key");
        }
        app()->setLocale('en');
    }

    // ---- Stage 3b -------------------------------------------------------------------------------------------------

    public function test_empty_upcoming_state_offers_a_primary_booking_button_with_the_same_route(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression('#<a class="btn btn-primary btn-sm cc-empty-cta" href="'.preg_quote(route('patient.appointments.create'), '#').'">#', $html);
        $this->assertStringContainsString(__('dashboard.book_appt'), $html);
    }

    public function test_next_appointment_has_exactly_one_primary_action_per_state(): void
    {
        $online = $this->render(['upcoming' => 1, 'nextAppointments' => collect([$this->appt(901, Carbon::now()->addDay()->toDateString(), '09:30:00', 'CONFIRMED', 'ONLINE', 'Dr First')])]);
        preg_match('#<div class="cc-next-actions">(.*?)</div>#s', $online, $m);
        $this->assertStringContainsString('btn btn-primary btn-sm" href="'.route('video.room', 901), $m[1]);
        $this->assertStringContainsString('btn btn-outline-primary btn-sm" href="'.route('appointments.show', 901), $m[1]);
        $this->assertSame(1, substr_count($m[1], 'btn-primary btn-sm'));

        // no video link (in person): details becomes the primary action, it keeps its route
        $inPerson = $this->render(['upcoming' => 1, 'nextAppointments' => collect([$this->appt(902, Carbon::now()->addDay()->toDateString(), '09:30:00', 'CONFIRMED', 'IN_PERSON', 'Dr First')])]);
        preg_match('#<div class="cc-next-actions">(.*?)</div>#s', $inPerson, $m);
        $this->assertStringContainsString('btn btn-primary btn-sm" href="'.route('appointments.show', 902), $m[1]);
        $this->assertStringNotContainsString('video', $m[1]);
    }

    public function test_recent_cards_use_the_even_height_grid_and_translated_month_names(): void
    {
        $rx = (new \App\Models\Prescription)->forceFill(['id' => 1, 'prescription_date' => '2026-03-05', 'status' => 'issued']);
        $rx->setRelation('doctor', (new Doctor)->forceFill(['id' => 2, 'full_name' => 'Dr M']));
        $visit = $this->appt(950, '2026-03-05', '08:00:00', 'COMPLETED', 'IN_PERSON', 'Dr M');

        $html = $this->render(['recentPrescriptions' => collect([$rx]), 'recentVisits' => collect([$visit])]);
        $this->assertStringContainsString('cc-grid cc-grid--halves cc-grid--even', $html);
        $this->assertStringContainsString('05 Mar 2026', $html);

        foreach (['hi', 'gu'] as $loc) {
            $local = $this->render(['recentPrescriptions' => collect([$rx]), 'recentVisits' => collect([$visit])], $loc);
            $this->assertStringNotContainsString('05 Mar 2026', $local, "month must follow the {$loc} locale");
        }
        app()->setLocale('en');
    }

    public function test_stage_3b_adds_no_hard_coded_text_and_no_new_translation_keys(): void
    {
        $view = file_get_contents(resource_path('views/dashboards/patient.blade.php'));
        $this->assertStringNotContainsString('>Book an appointment<', $view);
        $this->assertStringContainsString("__('dashboard.book_appt')", $view);
        foreach (['en', 'hi', 'gu'] as $l) {
            $this->assertSame(
                array_keys(require lang_path("en/dashboard.php")),
                array_keys(require lang_path("{$l}/dashboard.php")),
                "dashboard keys must stay at parity ({$l})"
            );
        }
    }

    public function test_reduced_motion_block_covers_the_dashboard_hover_motion(): void
    {
        $css = file_get_contents(resource_path('css/shell.css'));
        preg_match('/@media \(prefers-reduced-motion: reduce\) \{(.*?)\n\}/s', $css, $m);
        foreach (['.cc-action:hover', '.cc-action:hover .cc-action-chev', '.cc-link-row:hover .cc-link-chev', '.cc-kpi-row > *'] as $needle) {
            $this->assertStringContainsString($needle, $m[1], "reduced-motion must neutralise {$needle}");
        }
    }
}
