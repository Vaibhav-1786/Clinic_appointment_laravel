<?php

namespace Tests\Support;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Receptionist;
use App\Models\User;

/** Emulates "a different person in a fresh browser" inside one test (see TestCase::freshRequest). */
trait ActsAsRoles
{
    protected function asPatient(Patient $p): static
    {
        $this->freshRequest(true);

        return $this->actingAs(User::findOrFail($p->user_id));      // fresh instance, like a real request
    }

    protected function asDoctor(Doctor $d, Clinic $c): static
    {
        $this->freshRequest(true);

        return $this->withSession(['auth.clinic_id' => $c->id, 'auth.profile_id' => $d->id])->actingAs(User::findOrFail($d->user_id));
    }

    protected function asReceptionist(Receptionist $r): static
    {
        $this->freshRequest(true);

        return $this->withSession(['auth.clinic_id' => $r->clinic_id, 'auth.profile_id' => $r->id])->actingAs(User::findOrFail($r->user_id));
    }
}
