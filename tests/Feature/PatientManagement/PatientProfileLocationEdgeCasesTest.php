<?php

namespace Tests\Feature\PatientManagement;

use App\Models\Area;
use App\Models\City;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * State / City / free-text Area on the patient profile: partial updates and every way the state or city can change.
 * Rule under test: a legacy area_id belongs to one city (and state) and must never survive a change of either;
 * the typed area_name is user data and is only changed when the user sends it.
 */
class PatientProfileLocationEdgeCasesTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    /** @return array{0: Patient, 1: array{s1:\App\Models\State,c1:City,c1b:City,a1:Area,s2:\App\Models\State,c2:City}} patient living in s1/c1 with legacy area a1 + typed text */
    private function setUpPatient(): array
    {
        [$s1, $c1, $a1] = Fixtures::location();
        [$s2, $c2] = Fixtures::location();
        $c1b = City::create(['state_id' => $s1->id, 'name' => 'Second City of S1']);
        $patient = Fixtures::patient();
        $patient->forceFill(['state_id' => $s1->id, 'city_id' => $c1->id, 'area_id' => $a1->id, 'area_name' => 'Navrangpura'])->save();

        return [$patient, compact('s1', 'c1', 'c1b', 'a1', 's2', 'c2')];
    }

    private function putProfile(Patient $p, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->asPatient($p)->put(route('patient.profile.update'), $data);
    }

    private function loc(Patient $p): array
    {
        $p->refresh();

        return [$p->state_id, $p->city_id, $p->area_id, $p->area_name];
    }

    public function test_a_non_location_update_leaves_the_whole_location_untouched(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['phone' => '9000012345', 'allergies' => 'Dust'])->assertSessionHas('status');

        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Navrangpura'], $this->loc($p));
    }

    public function test_resending_the_same_state_or_city_changes_nothing(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['state_id' => $x['s1']->id])->assertSessionHas('status');                                     // same state, no city sent
        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Navrangpura'], $this->loc($p));

        $this->putProfile($p, ['state_id' => $x['s1']->id, 'city_id' => $x['c1']->id])->assertSessionHas('status');          // same city
        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Navrangpura'], $this->loc($p), 'legacy id survives when the city is unchanged');
    }

    public function test_area_name_alone_is_a_valid_partial_update_and_keeps_the_legacy_id(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['area_name' => '  Bodakdev   Road '])->assertSessionHas('status');

        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Bodakdev Road'], $this->loc($p), 'whitespace collapsed; state, city and area_id untouched');
    }

    public function test_blank_area_name_clears_the_text_and_an_array_is_rejected(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['area_name' => '   '])->assertSessionHas('status');
        $this->assertNull($p->refresh()->area_name);
        $this->assertSame($x['a1']->id, $p->area_id, 'clearing the text does not touch the legacy id');

        $this->putProfile($p, ['area_name' => ['x']])->assertSessionHasErrors('area_name');
        $this->assertNull($p->refresh()->area_name);
    }

    public function test_city_only_update_is_checked_against_the_saved_state_and_clears_the_legacy_area(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['city_id' => $x['c2']->id])->assertSessionHasErrors('city_id');                                // city of another state
        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Navrangpura'], $this->loc($p), 'a rejected request changes nothing');

        $this->putProfile($p, ['city_id' => $x['c1b']->id])->assertSessionHas('status');                                      // another city, same saved state
        $this->assertSame([$x['s1']->id, $x['c1b']->id, null, 'Navrangpura'], $this->loc($p), 'legacy id cleared; typed text kept (user data)');
    }

    public function test_changing_state_and_city_together_clears_the_legacy_area_and_uses_the_sent_text(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['state_id' => $x['s2']->id, 'city_id' => $x['c2']->id, 'area_name' => 'Elsewhere'])->assertSessionHas('status');

        $this->assertSame([$x['s2']->id, $x['c2']->id, null, 'Elsewhere'], $this->loc($p));
    }

    public function test_changing_state_with_a_city_of_the_old_state_is_rejected_and_nothing_is_saved(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['state_id' => $x['s2']->id, 'city_id' => $x['c1']->id, 'area_name' => 'Nope'])->assertSessionHasErrors('city_id');

        $this->assertSame([$x['s1']->id, $x['c1']->id, $x['a1']->id, 'Navrangpura'], $this->loc($p));
    }

    public function test_changing_state_without_a_city_clears_city_and_legacy_area_but_keeps_typed_text(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['state_id' => $x['s2']->id])->assertSessionHas('status');

        $this->assertSame([$x['s2']->id, null, null, 'Navrangpura'], $this->loc($p));
    }

    public function test_clearing_the_state_clears_city_and_legacy_area(): void
    {
        [$p, $x] = $this->setUpPatient();

        $this->putProfile($p, ['state_id' => ''])->assertSessionHas('status');

        $this->assertSame([null, null, null, 'Navrangpura'], $this->loc($p));
    }

    public function test_state_change_with_an_explicit_empty_city_still_clears_a_stray_legacy_area(): void
    {
        [$p, $x] = $this->setUpPatient();
        $p->forceFill(['city_id' => null])->save();                       // legacy data: an area id without a city

        $this->putProfile($p, ['state_id' => $x['s2']->id, 'city_id' => ''])->assertSessionHas('status');

        $this->assertSame([$x['s2']->id, null, null, 'Navrangpura'], $this->loc($p), 'the old state\'s area id must not survive a state change');
    }

    public function test_a_posted_legacy_area_id_is_ignored(): void
    {
        [$p, $x] = $this->setUpPatient();
        $other = Area::create(['city_id' => $x['c1']->id, 'name' => 'Injected Area']);

        $this->putProfile($p, ['area_id' => $other->id, 'area_name' => 'Navrangpura'])->assertSessionHas('status');

        $this->assertSame($x['a1']->id, $p->refresh()->area_id, 'area_id can only be changed by the system, never by the browser');
    }
}
