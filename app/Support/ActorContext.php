<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Who is acting, and in which clinic. Staff context comes from the SERVER-SIDE session written at login
 * (never from a request parameter), so a user cannot "switch" clinic by editing a form field.
 */
final class ActorContext
{
    public function __construct(
        public readonly User $user,
        public readonly string $role,
        public readonly ?int $profileId,
        public readonly ?int $clinicId,
    ) {}

    /**
     * The front-desk identity of this request: the signed-in receptionist (clinic uses receptionists) or the doctor running the
     * desk of a doctor-managed clinic. Anyone else - including a receptionist of a doctor-managed clinic - gets a 403.
     */
    public function desk(): \App\Models\Receptionist
    {
        $desk = app(\App\Services\Clinics\FrontDesk::class)->actor($this->user, $this->clinicId);
        abort_if($desk === null, 403, 'Front-desk tasks are not available for this account at this clinic.');

        return $desk;
    }

    public static function from(Request $request): self
    {
        $user = $request->user();

        return new self(
            $user,
            $user->role,
            $request->session()->get('auth.profile_id') !== null ? (int) $request->session()->get('auth.profile_id') : null,
            $request->session()->get('auth.clinic_id') !== null ? (int) $request->session()->get('auth.clinic_id') : null,
        );
    }
}
