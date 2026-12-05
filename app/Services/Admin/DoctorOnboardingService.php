<?php

namespace App\Services\Admin;

use App\Models\Clinic;
use App\Models\DoctorApplication;
use App\Models\DoctorDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Admin-entered doctor: records the application, stores + verifies the uploaded documents, then runs the
 * normal approval so the clinic/hospital, doctor, Doctor ID and Clinic ID are
 * system-generated and the doctor sets their own password through an e-mailed one-time link by one code path (ApplicationReviewService::approve). Everything is one transaction;
 * files written to disk are removed again if any later step fails.
 */
class DoctorOnboardingService
{
    private const REQUIRED = ['degree_certificate', 'medical_registration_certificate', 'identity_proof'];
    private const OPTIONAL = ['additional_certificate', 'profile_photo'];

    public function __construct(
        private readonly ApplicationReviewService $review,
        private readonly DocumentVerificationService $documents,
    ) {}

    /**
     * @param  array<string,mixed>  $data   validated form data
     * @param  array<string,UploadedFile>  $files   doc_type => file
     * @return array{application: DoctorApplication, credentials: array<string,mixed>, onboarding_email: \ArrayObject}
     */
    public function onboard(User $admin, array $data, array $files): array
    {
        $isNew = ($data['clinic_mode'] ?? null) === 'new';
        if (! $isNew && ! Clinic::query()->whereKey($data['existing_clinic_id'] ?? 0)->where('status', 'active')->where('approval_status', 'APPROVED')->exists()) {
            throw ValidationException::withMessages(['existing_clinic_id' => 'Choose an active, approved clinic or hospital.']);
        }

        $stored = [];
        try {
            return DB::transaction(function () use ($admin, $data, $files, $isNew, &$stored) {
                $application = DoctorApplication::create($this->applicationAttributes($admin, $data, $isNew));

                foreach (array_merge(self::REQUIRED, self::OPTIONAL) as $type) {
                    if (! isset($files[$type])) {
                        continue;
                    }
                    $doc = $this->documents->upload($application, $files[$type], $type, $admin);
                    $stored[] = $doc->file_path;
                    $this->documents->verify($doc, $admin);
                }

                $result = $this->review->approve($application, $admin);

                return ['application' => $result['application'], 'credentials' => $result['credentials'], 'onboarding_email' => $result['onboarding_email']];
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private function applicationAttributes(User $admin, array $d, bool $isNew): array
    {
        $name = trim(implode(' ', array_filter([$d['first_name'], $d['middle_name'] ?? null, $d['last_name']])));

        $a = [
            'status' => DoctorApplication::STATUS_PENDING,
            'full_name' => $name,
            'first_name' => $d['first_name'],
            'middle_name' => $d['middle_name'] ?? null,
            'last_name' => $d['last_name'],
            'dob' => $d['dob'],
            'gender' => $d['gender'],
            'mobile' => $d['mobile'],
            'email' => strtolower(trim($d['email'])),
            'address' => $d['address'],
            'state_id' => $d['state_id'],
            'city_id' => $d['city_id'],
            'area_name' => $d['area_name'] ?? null,
            'specialization' => $d['specialization'],
            'qualification' => $d['qualification'],
            'university' => $d['university'] ?? null,
            'registration_number' => $d['registration_number'],
            'registration_authority' => $d['registration_authority'],
            'registration_year' => $d['registration_year'] ?? null,
            'experience_years' => $d['experience_years'],
            'consultation_fee' => $d['consultation_fee'] ?? null,
            'bio' => $d['bio'] ?? null,
            'languages_known' => $d['languages_known'] ?? null,
            'created_by_admin_id' => $admin->id,
        ];

        if (! $isNew) {
            return $a + ['existing_clinic_id' => (int) $d['existing_clinic_id']];
        }

        return $a + [
            'clinic_name' => $d['clinic_name'],
            'org_type' => $d['org_type'],
            'clinic_state_id' => $d['clinic_state_id'],
            'clinic_city_id' => $d['clinic_city_id'],
            'clinic_area_name' => $d['clinic_area_name'] ?? null,
            'clinic_address' => $d['clinic_address'],
            'clinic_pincode' => $d['clinic_pincode'] ?? null,
            'clinic_phone' => $d['clinic_phone'],
            'clinic_email' => $d['clinic_email'] ?? null,
            'opening_time' => $d['opening_time'] ?? null,
            'closing_time' => $d['closing_time'] ?? null,
        ];
    }
}
