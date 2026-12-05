<?php

namespace Tests\Feature\ClinicalRecords;

use App\Services\Clinical\Interactions\InteractionChecker;
use App\Services\Clinical\Interactions\InteractionProvider;
use App\Services\Clinical\Interactions\InteractionReport;
use App\Services\Clinical\Interactions\LocalCatalogueProvider;
use Database\Seeders\ClinicalReferenceDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\ClinicalFixtures;
use Tests\TestCase;

class InteractionCheckerTest extends TestCase
{
    use RefreshDatabase;

    private function check(...$items): InteractionReport
    {
        [, $doctor, , $appt] = ClinicalFixtures::visit();

        return $this->checkFor($appt, $doctor, $items);
    }

    private function checkFor($appt, $doctor, array $items): InteractionReport
    {
        return $this->app->make(InteractionChecker::class)->check(ClinicalFixtures::draft($appt, $doctor, $items));
    }

    public function test_finds_interaction_both_by_catalogue_id_and_by_typed_name_with_dose_noise(): void
    {
        $w = ClinicalFixtures::medicine('Warfarin');
        $a = ClinicalFixtures::medicine('Aspirin', 'acetylsalicylic acid');
        ClinicalFixtures::interaction($w, $a, 'severe', 'Bleeding risk.');

        $byId = $this->check($w, $a);
        $this->assertSame(InteractionReport::WARNINGS, $byId->status);
        $this->assertSame('severe', $byId->highestSeverity());
        $this->assertTrue($byId->requiresAcknowledgement());

        $typed = $this->check('WARFARIN 5 mg tablets', 'acetylsalicylic acid');   // case, dose, form words and generic name all normalised
        $this->assertCount(1, $typed->interactions);
        $this->assertSame([], $typed->unchecked);
    }

    public function test_clear_result_never_claims_safety_and_unknown_drugs_are_listed_as_unchecked(): void
    {
        ClinicalFixtures::medicine('Paracetamol');
        $r = $this->check('Paracetamol', 'Mystery Herbal Tonic');
        $this->assertSame(InteractionReport::CLEAR, $r->status);
        $this->assertSame(['Mystery Herbal Tonic'], $r->unchecked);
        $this->assertFalse($r->requiresAcknowledgement(), 'unknown drugs are shown but do not block');
        $html = view('clinical._interaction-report', ['report' => $r])->render();
        $this->assertStringContainsString('limited reference data', $html);
        $this->assertStringContainsString('does not mean the combination is safe', $html);
        $this->assertStringContainsString('Mystery Herbal Tonic', $html);
        $this->assertStringNotContainsString('No interactions. Safe', $html);
    }

    public function test_moderate_interaction_warns_but_does_not_force_acknowledgement(): void
    {
        $a = ClinicalFixtures::medicine('Lisinopril');
        $b = ClinicalFixtures::medicine('Spironolactone');
        ClinicalFixtures::interaction($a, $b, 'moderate');
        $r = $this->check($a, $b);
        $this->assertSame('moderate', $r->highestSeverity());
        $this->assertFalse($r->requiresAcknowledgement());
    }

    public function test_provider_failure_fails_closed_as_unavailable_and_logs_no_clinical_data(): void
    {
        $this->app->bind(InteractionProvider::class, fn () => new class implements InteractionProvider {
            public function key(): string { return 'broken'; }
            public function label(): string { return 'Broken test provider'; }
            public function find(array $drugs): array { throw new RuntimeException('connection refused: patient Jane Doe warfarin'); }
        });
        \Illuminate\Support\Facades\Log::spy();
        $r = $this->check('Warfarin', 'Aspirin');

        $this->assertSame(InteractionReport::UNAVAILABLE, $r->status);
        $this->assertTrue($r->requiresAcknowledgement());
        $this->assertSame(['Warfarin', 'Aspirin'], $r->unchecked, 'nothing was checked');
        $this->assertStringContainsString('NOT been checked', $r->error);
        $html = view('clinical._interaction-report', ['report' => $r])->render();
        $this->assertStringContainsString('Check unavailable', $html);
        $this->assertStringNotContainsString('No interactions found', $html);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx) => ! str_contains(json_encode($ctx), 'Jane') && ! str_contains(json_encode($ctx), 'warfarin'))->once();
    }

    public function test_allergy_screen_matches_drug_names_and_catalogue_tags_and_works_when_provider_is_down(): void
    {
        [, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $patient->forceFill(['allergies' => 'Penicillin, Sulfa drugs'])->save();
        $tagged = ClinicalFixtures::medicine('Amoxicillin', 'amoxicillin', 'penicillin,beta-lactam');
        $r = $this->checkFor($appt, $doctor, [$tagged, 'Penicillin V']);
        $this->assertCount(2, $r->allergyAlerts);
        $this->assertSame(['catalogue allergen tags / generic name', 'drug name'], array_column($r->allergyAlerts, 'basis'));
        $this->assertTrue($r->requiresAcknowledgement());

        $this->app->bind(InteractionProvider::class, fn () => new class implements InteractionProvider {
            public function key(): string { return 'down'; }
            public function label(): string { return 'down'; }
            public function find(array $drugs): array { throw new RuntimeException('x'); }
        });
        $down = $this->checkFor($appt, $doctor, ['Penicillin V']);
        $this->assertSame(InteractionReport::UNAVAILABLE, $down->status);
        $this->assertCount(1, $down->allergyAlerts);
    }

    public function test_no_allergy_alert_when_allergies_blank_or_too_short_to_match(): void
    {
        [, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $patient->forceFill(['allergies' => 'NA, no'])->save();
        $this->assertSame([], $this->checkFor($appt, $doctor, ['Anything'])->allergyAlerts);
    }

    public function test_demo_seeder_is_idempotent_labelled_and_blocked_in_production(): void
    {
        $this->seed(ClinicalReferenceDemoSeeder::class);
        $this->seed(ClinicalReferenceDemoSeeder::class);
        $this->assertSame(12, \App\Models\DrugInteraction::count());
        $this->assertSame(12, \App\Models\DrugInteraction::where('source', ClinicalReferenceDemoSeeder::SOURCE)->count());
        $this->assertSame(21, \App\Models\Medicine::count());

        $r = $this->check('Warfarin', 'Ibuprofen', 'Simvastatin');
        $this->assertSame('severe', $r->highestSeverity());
        $this->assertStringContainsString('not a licensed clinical database', $r->providerLabel);

        [, $doctor, $patient, $appt] = ClinicalFixtures::visit();
        $patient->forceFill(['allergies' => 'Penicillin'])->save();
        $this->assertCount(1, $this->checkFor($appt, $doctor, [\App\Models\Medicine::where('name', 'Amoxicillin')->firstOrFail()])->allergyAlerts, 'demo allergen tags catch a penicillin allergy against amoxicillin');

        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        (new ClinicalReferenceDemoSeeder)->run();
    }

    public function test_unknown_configured_provider_is_a_loud_configuration_error(): void
    {
        config(['clinicconnect.clinical.interaction_provider' => 'nonsense']);
        $this->expectException(RuntimeException::class);
        $this->app->make(InteractionProvider::class);
    }

    public function test_normaliser(): void
    {
        $this->assertSame('warfarin', LocalCatalogueProvider::normalise('Warfarin 5 mg Tablets'));
        $this->assertSame('amoxicillin clavulanate', LocalCatalogueProvider::normalise('Amoxicillin  clavulanate 625mg'));
    }
}
