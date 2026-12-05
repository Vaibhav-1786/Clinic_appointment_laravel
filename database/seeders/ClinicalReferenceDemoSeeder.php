<?php

namespace Database\Seeders;

use App\Models\DrugInteraction;
use App\Models\Medicine;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * LIMITED DEMONSTRATION DATA for the Milestone 6 interaction checker.
 *
 * A small set of well-known, widely documented interactions so the feature can be exercised end to end.
 * It is NOT a licensed or complete clinical drug database, has not been clinically reviewed for ClinicConnect, and
 * must not be relied on for patient care. Every row is tagged source = 'demo-illustrative'. Production deployments
 * must load a licensed/maintained dataset into `medicines` / `drug_interactions` (or add an InteractionProvider).
 *
 * Idempotent. Refuses to run in production. Run explicitly:  php artisan db:seed --class=ClinicalReferenceDemoSeeder
 */
class ClinicalReferenceDemoSeeder extends Seeder
{
    public const SOURCE = 'demo-illustrative';

    private const MEDICINES = [
        'Warfarin' => 'warfarin', 'Aspirin' => 'acetylsalicylic acid', 'Ibuprofen' => 'ibuprofen', 'Simvastatin' => 'simvastatin',
        'Clarithromycin' => 'clarithromycin', 'Sildenafil' => 'sildenafil', 'Nitroglycerin' => 'glyceryl trinitrate', 'Tramadol' => 'tramadol',
        'Fluoxetine' => 'fluoxetine', 'Methotrexate' => 'methotrexate', 'Trimethoprim' => 'trimethoprim', 'Lisinopril' => 'lisinopril',
        'Spironolactone' => 'spironolactone', 'Clopidogrel' => 'clopidogrel', 'Omeprazole' => 'omeprazole', 'Digoxin' => 'digoxin',
        'Amiodarone' => 'amiodarone', 'Ciprofloxacin' => 'ciprofloxacin', 'Calcium carbonate' => 'calcium carbonate', 'Paracetamol' => 'acetaminophen',
        'Amoxicillin' => 'amoxicillin',
    ];

    /** Class tags so the allergy screen can catch e.g. a penicillin allergy against amoxicillin (the checker has no drug-class knowledge of its own). */
    private const ALLERGEN_TAGS = ['Amoxicillin' => 'penicillin,beta-lactam', 'Aspirin' => 'nsaid,salicylate', 'Ibuprofen' => 'nsaid', 'Trimethoprim' => 'sulfa,sulfonamide'];

    private const PAIRS = [
        ['Warfarin', 'Aspirin', 'severe', 'Increased risk of bleeding.'],
        ['Warfarin', 'Ibuprofen', 'severe', 'Increased risk of bleeding; NSAIDs also irritate the stomach lining.'],
        ['Simvastatin', 'Clarithromycin', 'severe', 'Raised statin levels; risk of serious muscle damage (rhabdomyolysis).'],
        ['Sildenafil', 'Nitroglycerin', 'severe', 'Can cause a dangerous drop in blood pressure.'],
        ['Tramadol', 'Fluoxetine', 'severe', 'Risk of serotonin syndrome and seizures.'],
        ['Methotrexate', 'Trimethoprim', 'severe', 'Increased methotrexate toxicity (bone-marrow suppression).'],
        ['Lisinopril', 'Spironolactone', 'moderate', 'Risk of high blood potassium (hyperkalaemia).'],
        ['Lisinopril', 'Ibuprofen', 'moderate', 'NSAIDs can blunt the blood-pressure effect and strain the kidneys.'],
        ['Clopidogrel', 'Omeprazole', 'moderate', 'Omeprazole may reduce the antiplatelet effect of clopidogrel.'],
        ['Digoxin', 'Amiodarone', 'moderate', 'Raised digoxin levels; watch for digoxin toxicity.'],
        ['Ciprofloxacin', 'Calcium carbonate', 'moderate', 'Calcium/antacids reduce ciprofloxacin absorption; separate the doses.'],
        ['Aspirin', 'Ibuprofen', 'moderate', 'Ibuprofen may blunt aspirin\'s antiplatelet effect; more stomach irritation.'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('ClinicalReferenceDemoSeeder holds demonstration data only and must never run in production.');
        }

        $ids = [];
        foreach (self::MEDICINES as $name => $generic) {
            $m = Medicine::query()->firstOrCreate(['name' => $name], ['generic_name' => $generic, 'category' => 'Demo reference', 'allergen_tags' => self::ALLERGEN_TAGS[$name] ?? null]);
            $ids[$name] = $m->id;
        }
        foreach (self::PAIRS as [$a, $b, $severity, $text]) {
            [$x, $y] = $ids[$a] < $ids[$b] ? [$ids[$a], $ids[$b]] : [$ids[$b], $ids[$a]];
            DrugInteraction::query()->firstOrCreate(['medicine_a_id' => $x, 'medicine_b_id' => $y], ['severity' => $severity, 'description' => $text, 'source' => self::SOURCE]);
        }
    }
}
