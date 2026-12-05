<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Area;
use App\Models\City;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\State;
use App\Services\Clinics\ClinicDiscoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ClinicDiscoveryTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    /** @return array{0: State, 1: City, 2: Area} */
    private function place(string $tag): array
    {
        $s = State::create(['name' => "State $tag"]);
        $c = City::create(['state_id' => $s->id, 'name' => "City $tag"]);
        $a = Area::create(['city_id' => $c->id, 'name' => "Area $tag"]);

        return [$s, $c, $a];
    }

    private function clinicAt(array $place, string $name, array $attrs = []): Clinic
    {
        return Clinic::create(array_merge(['name' => $name, 'clinic_code' => 'CLN-'.strtoupper(substr(md5($name), 0, 8)), 'state_id' => $place[0]->id, 'city_id' => $place[1]->id, 'area_id' => $place[2]->id, 'address' => '1 Test Street'], $attrs));
    }

    public function test_the_directory_is_public_and_lists_discoverable_clinics_only(): void
    {
        $p = $this->place('A');
        $this->clinicAt($p, 'Visible Clinic');
        $this->clinicAt($p, 'Inactive Clinic', ['status' => 'inactive']);
        $this->clinicAt($p, 'Pending Clinic', ['approval_status' => 'PENDING']);
        $this->clinicAt($p, 'Rejected Clinic', ['approval_status' => 'REJECTED']);

        $r = $this->get(route('clinics.index'))->assertOk();   // no login
        $r->assertSee('Visible Clinic')->assertDontSee('Inactive Clinic')->assertDontSee('Pending Clinic')->assertDontSee('Rejected Clinic');
        $this->assertSame(1, $r->viewData('clinics')->total());
    }

    public function test_state_city_area_filters_work_and_respect_each_other(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $a2 = Area::create(['city_id' => $a[1]->id, 'name' => 'Second Area A']);
        $this->clinicAt($a, 'Alpha Clinic');
        $this->clinicAt([$a[0], $a[1], $a2], 'Alpha Two Clinic');
        $this->clinicAt($b, 'Beta Clinic');
        $names = fn ($r) => $r->viewData('clinics')->pluck('name')->sort()->values()->all();

        $this->assertSame(['Alpha Clinic', 'Alpha Two Clinic', 'Beta Clinic'], $names($this->get(route('clinics.index'))));
        $this->assertSame(['Alpha Clinic', 'Alpha Two Clinic'], $names($this->get(route('clinics.index', ['state_id' => $a[0]->id]))));
        $this->assertSame(['Alpha Clinic', 'Alpha Two Clinic'], $names($this->get(route('clinics.index', ['state_id' => $a[0]->id, 'city_id' => $a[1]->id]))));
        $this->assertSame(['Alpha Two Clinic'], $names($this->get(route('clinics.index', ['state_id' => $a[0]->id, 'city_id' => $a[1]->id, 'area_id' => $a2->id]))), 'legacy area_id links still work');
        $this->assertSame(['Alpha Two Clinic'], $names($this->get(route('clinics.index', ['city_id' => $a[1]->id, 'area_name' => 'second area']))), 'text filter, case-insensitive, matches legacy Area names');
        $this->assertSame([], $names($this->get(route('clinics.index', ['state_id' => $a[0]->id, 'city_id' => $b[1]->id]))), 'a city of another state matches nothing');
        $this->assertSame([], $names($this->get(route('clinics.index', ['city_id' => $a[1]->id, 'area_id' => $b[2]->id]))), 'an area of another city matches nothing');
    }

    public function test_city_dropdown_only_contains_children_of_the_selection(): void
    {
        $a = $this->place('A');
        $b = $this->place('B');
        $this->clinicAt($a, 'Alpha');

        $r = $this->get(route('clinics.index'))->assertOk();
        $this->assertTrue($r->viewData('cities')->isEmpty(), 'no state chosen: no cities offered');
        $r->assertSee('Choose a state first');

        $r = $this->get(route('clinics.index', ['state_id' => $a[0]->id]));
        $this->assertSame([$a[1]->id], $r->viewData('cities')->pluck('id')->all());
        $r = $this->get(route('clinics.index', ['state_id' => $a[0]->id, 'city_id' => $a[1]->id]));
        $r->assertSee('name="area_name"', false)->assertDontSee('name="area_id"', false);
        $this->assertSame(2, $r->viewData('states')->count());
        $r->assertSee('State A')->assertSee('State B');
    }

    public function test_search_by_name_or_address_escapes_wildcards(): void
    {
        $p = $this->place('A');
        $this->clinicAt($p, 'City Care Clinic', ['address' => '12 Lake Road']);
        $this->clinicAt($p, 'Hill Medical', ['address' => '9 Hill Street']);
        $names = fn ($q) => $this->get(route('clinics.index', ['q' => $q]))->viewData('clinics')->pluck('name')->sort()->values()->all();

        $this->assertSame(['City Care Clinic'], $names('care'));
        $this->assertSame(['Hill Medical'], $names('hill street'));
        $this->assertSame([], $names('nonexistent'));
        $this->assertSame([], $names('%'), 'a literal % must not act as a wildcard');
        $this->assertSame([], $names('_'));
        $this->assertSame([], $names("' OR 1=1 --"));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('clinics'));
    }

    public function test_specialty_filter_uses_only_bookable_doctors(): void
    {
        $p = $this->place('A');
        $cardio = $this->clinicAt($p, 'Heart Clinic');
        $skin = $this->clinicAt($p, 'Skin Clinic');
        $d1 = Fixtures::doctor($cardio, ['specialization' => 'Cardiology']);
        $d2 = Fixtures::doctor($skin, ['specialization' => 'Dermatology']);
        $hidden = Fixtures::doctor($skin, ['specialization' => 'Neurology', 'verification_status' => 'PENDING']);
        $names = fn ($sp) => $this->get(route('clinics.index', ['specialization' => $sp]))->viewData('clinics')->pluck('name')->all();

        $this->assertSame(['Heart Clinic'], $names('Cardiology'));
        $this->assertSame(['Skin Clinic'], $names('Dermatology'));
        $this->assertSame([], $names('Neurology'), 'an unverified doctor does not make a clinic discoverable by that specialty');
        $this->assertEqualsCanonicalizing(['Cardiology', 'Dermatology'], $this->get(route('clinics.index'))->viewData('specializations')->all());
        $this->get(route('clinics.index', ['specialization' => 'Cardiology']))->assertSee('Heart Clinic');
    }

    public function test_pagination_and_stable_query_count(): void
    {
        $p = $this->place('A');
        foreach (range(1, 30) as $i) {
            $c = $this->clinicAt($p, sprintf('Clinic %02d', $i));
            Fixtures::doctor($c, ['specialization' => 'General']);
        }
        $this->get(route('clinics.index'));     // warm anything lazy
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->get(route('clinics.index'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(12, $r->viewData('clinics')->count());
        $this->assertSame(30, $r->viewData('clinics')->total());
        $this->assertLessThanOrEqual(12, $queries, "query count must not grow with the number of clinics (was $queries)");
        $this->assertSame('Clinic 13', $this->get(route('clinics.index', ['page' => 2]))->viewData('clinics')->first()->name);
        $this->assertSame(6, $this->get(route('clinics.index', ['page' => 3]))->viewData('clinics')->count());
        $this->get(route('clinics.index', ['page' => 2]))->assertSee('page=3', false);
    }

    public function test_invalid_filters_are_rejected_safely(): void
    {
        $p = $this->place('A');
        $this->clinicAt($p, 'Alpha');
        foreach ([['state_id' => 'abc'], ['city_id' => '-1'], ['area_id' => '1;DROP'], ['area_name' => str_repeat('x', 151)], ['page' => '0'], ['page' => '99999999'], ['q' => str_repeat('x', 101)], ['state_id' => ['a']]] as $bad) {
            $r = $this->from(route('clinics.index'))->get(route('clinics.index', $bad));
            $r->assertRedirect(route('clinics.index'));
            $r->assertSessionHasErrors();
        }
        $this->get(route('clinics.index', ['state_id' => 999999]))->assertOk()->assertSee('No clinics match');
    }

    public function test_empty_states(): void
    {
        $this->get(route('clinics.index'))->assertOk()->assertSee('No clinics match these filters')->assertSee('0 clinics found');
        $p = $this->place('A');
        $this->clinicAt($p, 'Only One');
        $this->get(route('clinics.index', ['q' => 'zzz']))->assertSee('No clinics match these filters')->assertSee('Clear filters');
        $this->get(route('clinics.index'))->assertSee('1 clinic found');
    }

    public function test_clinic_detail_is_public_but_only_for_discoverable_clinics(): void
    {
        $p = $this->place('A');
        $ok = $this->clinicAt($p, 'Detail Clinic', ['contact_number' => '0123456789', 'about' => 'We care.', 'facilities' => 'Lab, X-ray']);
        $inactive = $this->clinicAt($p, 'Closed Clinic', ['status' => 'inactive']);
        $pending = $this->clinicAt($p, 'Awaiting Clinic', ['approval_status' => 'PENDING']);

        $this->get(route('clinics.show', $ok->id))->assertOk()->assertSee('Detail Clinic')->assertSee('0123456789')->assertSee('We care.')->assertSee('Lab, X-ray');
        $this->get(route('clinics.show', $inactive->id))->assertNotFound();
        $this->get(route('clinics.show', $pending->id))->assertNotFound();
        $this->get(route('clinics.show', 999999))->assertNotFound();
        $this->get('/clinics/abc')->assertNotFound();
    }

    public function test_internal_clinic_data_is_never_public(): void
    {
        $p = $this->place('A');
        $c = $this->clinicAt($p, 'Secret Clinic', ['clinic_code' => 'CLN-SECRET99', 'rejection_reason' => 'internal note about fraud']);
        Fixtures::doctor($c, ['specialization' => 'General']);

        foreach ([route('clinics.index'), route('clinics.show', $c->id)] as $url) {
            $body = $this->get($url)->assertOk()->getContent();
            foreach (['CLN-SECRET99', 'internal note about fraud', 'approval_status', 'APPROVED'] as $secret) {
                $this->assertStringNotContainsString($secret, $body, "$secret leaked on $url");
            }
        }
        $found = app(ClinicDiscoveryService::class)->find($c->id);
        $this->assertEmpty(array_diff(array_keys($found[0]->getAttributes()), ClinicDiscoveryService::PUBLIC_COLUMNS), 'only whitelisted columns are loaded from the database');
        $this->assertNotContains('clinic_code', array_keys($found[0]->getAttributes()));
        $this->assertNotContains('clinic_code', ClinicDiscoveryService::PUBLIC_COLUMNS);
    }

    public function test_doctor_list_shows_only_bookable_doctors_and_the_right_call_to_action(): void
    {
        $p = $this->place('A');
        $c = $this->clinicAt($p, 'Doctors Clinic');
        $good = Fixtures::doctor($c, ['full_name' => 'Good Doc', 'specialization' => 'General']);
        Fixtures::doctor($c, ['full_name' => 'Unverified Doc', 'verification_status' => 'PENDING']);
        Fixtures::doctor($c, ['full_name' => 'Inactive Doc', 'is_active' => 0]);
        $left = Fixtures::doctor($c, ['full_name' => 'Left Doc']);
        ClinicDoctor::where('doctor_id', $left->id)->update(['status' => 'inactive']);

        $guest = $this->get(route('clinics.show', $c->id))->assertSee('Good Doc')->assertDontSee('Unverified Doc')->assertDontSee('Inactive Doc')->assertDontSee('Left Doc');
        $guest->assertSee('Log in to book');

        $patient = Fixtures::livesWhereClinicIs(Fixtures::patient(), $c);   // patients see clinics of their own city
        $this->asPatient($patient)->get(route('clinics.show', $c->id))->assertSee(e(route('patient.appointments.create', ['clinic_id' => $c->id, 'doctor_id' => $good->id])), false);
        $this->asPatient($patient)->get(route('patient.appointments.create', ['clinic_id' => $c->id, 'doctor_id' => $good->id]))
            ->assertSee('data-selected="'.$c->id.'"', false)->assertSee('data-selected="'.$good->id.'"', false);
    }

    public function test_clinic_html_is_escaped_and_navigation_exposes_the_directory(): void
    {
        $p = $this->place('A');
        $c = $this->clinicAt($p, '<script>alert(1)</script> Clinic', ['about' => '<b>bold</b>']);
        $this->get(route('clinics.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->get(route('clinics.show', $c->id))->assertDontSee('<b>bold</b>', false);
        $this->get(route('home'))->assertSee(route('clinics.index'), false);
    }
}
