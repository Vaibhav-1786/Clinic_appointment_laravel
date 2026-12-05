<?php

namespace App\Services\Billing;

use App\Models\FamilyMember;
use App\Models\InsuranceProfile;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Insurance PROFILE storage and manual coverage records only. There is no insurer verification, claim submission or auto-approval.
 * Policy numbers / member ids are encrypted at rest (new writes) and masked on screen; they are never written to logs.
 */
class InsuranceService
{
    public const TYPES = ['Individual', 'Family Floater', 'Group/Employer', 'Government Scheme', 'Other'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string,mixed> $d validated fields */
    public function create(Patient $patient, User $actor, array $d): InsuranceProfile
    {
        return DB::transaction(function () use ($patient, $actor, $d) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();   // serialises primary-flag changes per patient
            $this->assertRules($patient, $d);
            $p = new InsuranceProfile($this->clean($d));
            $p->patient_id = $patient->id;
            $p->is_active = true;
            $hasPrimary = InsuranceProfile::query()->where('patient_id', $patient->id)->where('is_active', 1)->where('is_primary', 1)->exists();
            $p->is_primary = ! empty($d['is_primary']) || ! $hasPrimary;
            if ($p->is_primary) {
                InsuranceProfile::query()->where('patient_id', $patient->id)->update(['is_primary' => 0]);
            }
            $p->save();
            $this->audit->log($actor->id, $actor->role, 'INSURANCE_CREATED', "insurance_id={$p->id}");

            return $p;
        });
    }

    public function update(InsuranceProfile $profile, User $actor, array $d): InsuranceProfile
    {
        return DB::transaction(function () use ($profile, $actor, $d) {
            $patient = Patient::query()->whereKey($profile->patient_id)->lockForUpdate()->firstOrFail();
            $p = InsuranceProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $this->assertRules($patient, $d);
            $p->fill($this->clean($d))->save();
            $this->audit->log($actor->id, $actor->role, 'INSURANCE_UPDATED', "insurance_id={$p->id}");

            return $p;
        });
    }

    public function setPrimary(InsuranceProfile $profile, User $actor): void
    {
        DB::transaction(function () use ($profile, $actor) {
            Patient::query()->whereKey($profile->patient_id)->lockForUpdate()->firstOrFail();
            $p = InsuranceProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if (! $p->is_active) {
                throw new BillingException('An inactive policy cannot be primary.');
            }
            InsuranceProfile::query()->where('patient_id', $p->patient_id)->update(['is_primary' => 0]);
            $p->forceFill(['is_primary' => 1])->save();
            $this->audit->log($actor->id, $actor->role, 'INSURANCE_PRIMARY_SET', "insurance_id={$p->id}");
        });
    }

    /** Deletes an unused profile; a profile already attached to an invoice is deactivated instead (invoice history stays intact). @return string 'deleted'|'deactivated' */
    public function remove(InsuranceProfile $profile, User $actor): string
    {
        return DB::transaction(function () use ($profile, $actor) {
            Patient::query()->whereKey($profile->patient_id)->lockForUpdate()->firstOrFail();
            $p = InsuranceProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if (Invoice::query()->where('insurance_profile_id', $p->id)->exists()) {
                $p->forceFill(['is_active' => 0, 'is_primary' => 0])->save();
                $this->audit->log($actor->id, $actor->role, 'INSURANCE_DEACTIVATED', "insurance_id={$p->id}");

                return 'deactivated';
            }
            $id = $p->id;
            $p->delete();
            $this->audit->log($actor->id, $actor->role, 'INSURANCE_DELETED', "insurance_id=$id");

            return 'deleted';
        });
    }

    private function assertRules(Patient $patient, array $d): void
    {
        if (! empty($d['family_member_id']) && ! FamilyMember::query()->where('patient_id', $patient->id)->whereKey($d['family_member_id'])->exists()) {
            throw new BillingException('That family member is not on your account.', BillingException::FORBIDDEN);
        }
        if (! empty($d['valid_from']) && ! empty($d['valid_until']) && $d['valid_until'] < $d['valid_from']) {
            throw new BillingException('The end date cannot be before the start date.');
        }
    }

    /** @return array<string,mixed> only the writable columns, no ownership/primary flags */
    private function clean(array $d): array
    {
        $out = [];
        foreach (['provider', 'policy_number', 'member_id', 'policy_holder_name', 'valid_from', 'valid_until', 'policy_type', 'sum_insured', 'coverage_percent', 'coverage_details', 'family_member_id'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = ($d[$k] === '' ? null : $d[$k]);
            }
        }

        return $out;
    }
}
