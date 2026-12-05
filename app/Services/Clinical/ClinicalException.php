<?php

namespace App\Services\Clinical;

use App\Services\Appointments\BookingException;

/** A clinical business-rule failure with a message safe to show to the user (same shape as BookingException, so controllers reuse HandlesBookingErrors). */
class ClinicalException extends BookingException {}
