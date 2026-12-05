<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when code tries to alter a financial record that must be immutable (issued invoice, payment, history). */
class FinancialIntegrityException extends RuntimeException {}
