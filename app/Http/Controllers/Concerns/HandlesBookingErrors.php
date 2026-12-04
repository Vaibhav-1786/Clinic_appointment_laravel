<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Appointments\BookingException;
use Illuminate\Http\RedirectResponse;

trait HandlesBookingErrors
{
    /** Run a service call; show its user-safe message on failure (the input is kept so the form is not lost). */
    protected function attempt(callable $fn, string $success): RedirectResponse
    {
        try {
            $fn();
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', $success);
    }
}
