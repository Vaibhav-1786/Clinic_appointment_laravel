<?php

namespace App\Services\Billing;

use App\Services\Appointments\BookingException;

/** A billing business-rule failure with a message that is safe to show to the user (reuses the HandlesBookingErrors controller trait). */
class BillingException extends BookingException {}
