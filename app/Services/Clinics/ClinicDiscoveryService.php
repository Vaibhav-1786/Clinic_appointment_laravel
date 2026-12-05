<?php

namespace App\Services\Clinics;

use App\Models\Area;
use App\Models\City;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\State;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PUBLIC clinic discovery (no login). Only the columns listed in PUBLIC_COLUMNS ever leave the database:
 * the original used SELECT c.* on the detail page, which exposed clinic_code (a staff login credential),
 * approval/rejection data, capacity and admin ids. A clinic is discoverable only when it is active AND approved.
 */
class ClinicDiscoveryService
{
    public const PUBLIC_COLUMNS = [
        'id', 'name', 'type', 'address', 'pincode', 'state_id', 'city_id', 'area_id', 'area_name', 'contact_number', 'email', 'website',
        'opening_time', 'closing_time', 'working_days', 'emergency_service', 'emergency_contact', 'facilities', 'about',
    ];

    public function states(): Collection
    {
        return State::query()->orderBy('name')->get(['id', 'name']);
    }

    public function cities(?int $stateId): Collection
    {
        return $stateId ? City::query()->where('state_id', $stateId)->orderBy('name')->get(['id', 'name']) : collect();
    }

    public function areas(?int $cityId): Collection
    {
        return $cityId ? Area::query()->where('city_id', $cityId)->orderBy('name')->get(['id', 'name']) : collect();
    }

    /** Specialisations that exist among bookable doctors of discoverable clinics (optionally only clinics of one city). */
    public function specializations(?int $cityId = null): Collection
    {
        return Doctor::query()->where('is_active', 1)->where('verification_status', 'APPROVED')->whereNotNull('specialization')->where('specialization', '!=', '')
            ->whereIn('id', DB::table('clinic_doctors')->join('clinics', 'clinics.id', '=', 'clinic_doctors.clinic_id')
                ->where('clinic_doctors.status', 'active')->where('clinics.status', 'active')->where('clinics.approval_status', 'APPROVED')
                ->when($cityId, fn ($q) => $q->where('clinics.city_id', $cityId))->select('clinic_doctors.doctor_id'))
            ->distinct()->orderBy('specialization')->pluck('specialization');
    }

    /** @param array{state_id?:?int,city_id?:?int,area_id?:?int,area_name?:?string,q?:?string,specialization?:?string} $f */
    public function search(array $f, int $perPage = 12): LengthAwarePaginator
    {
        $q = $this->discoverable()->select(self::PUBLIC_COLUMNS)->with(['state:id,name', 'city:id,name', 'area:id,name']);

        foreach (['state_id', 'city_id', 'area_id'] as $col) {
            if (! empty($f[$col])) {
                $q->where($col, (int) $f[$col]);
            }
        }
        if (! empty($f['area_name'])) {
            $q->areaLike((string) $f['area_name']);
        }
        if (! empty($f['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('address', 'like', $term));
        }
        if (! empty($f['specialization'])) {
            $q->whereIn('id', DB::table('clinic_doctors')->join('doctors', 'doctors.id', '=', 'clinic_doctors.doctor_id')
                ->where('clinic_doctors.status', 'active')->where('doctors.is_active', 1)->where('doctors.verification_status', 'APPROVED')
                ->where('doctors.specialization', $f['specialization'])->select('clinic_doctors.clinic_id'));
        }

        $page = $q->orderBy('name')->paginate($perPage)->withQueryString();

        // One extra query for the whole page (no N+1): bookable doctors + specialisations per clinic.
        $ids = $page->pluck('id')->all();
        $docs = $ids === [] ? collect() : $this->doctorsFor($ids)->groupBy('clinic_id');
        $page->getCollection()->each(function (Clinic $c) use ($docs) {
            $d = $docs->get($c->id, collect());
            $c->setRelation('publicDoctors', $d);
            $c->setAttribute('specializations', $d->pluck('specialization')->filter()->unique()->sort()->values()->all());
        });

        return $page;
    }

    /** @return array{0: Clinic, 1: Collection}|null */
    public function find(int $id): ?array
    {
        $clinic = $this->discoverable()->select(self::PUBLIC_COLUMNS)->with(['state:id,name', 'city:id,name', 'area:id,name'])->find($id);

        return $clinic ? [$clinic, $this->doctorsFor([$clinic->id])] : null;
    }

    private function discoverable()
    {
        return Clinic::query()->where('status', 'active')->where('approval_status', 'APPROVED');
    }

    private function doctorsFor(array $clinicIds): Collection
    {
        // `verified` is true only when an Admin granted the VERIFIED_DOCTOR badge (doctor_verification_badges) and has not revoked it.
        return DB::table('clinic_doctors')->join('doctors', 'doctors.id', '=', 'clinic_doctors.doctor_id')
            ->leftJoin('doctor_verification_badges as vb', fn ($j) => $j->on('vb.doctor_id', '=', 'doctors.id')->where('vb.badge_type', 'VERIFIED_DOCTOR')->where('vb.is_granted', 1)->whereNull('vb.revoked_at'))
            ->whereIn('clinic_doctors.clinic_id', $clinicIds)->where('clinic_doctors.status', 'active')
            ->where('doctors.is_active', 1)->where('doctors.verification_status', 'APPROVED')
            ->orderBy('doctors.full_name')
            ->get(['clinic_doctors.clinic_id', 'doctors.id', 'doctors.full_name', 'doctors.specialization', 'doctors.qualification', 'doctors.experience_years', 'doctors.consultation_fee', DB::raw('(vb.id IS NOT NULL) as verified')]);
    }
}
