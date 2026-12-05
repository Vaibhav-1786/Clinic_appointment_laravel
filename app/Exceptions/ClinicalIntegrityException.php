<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when code tries to alter a clinical record that must be immutable (finalized prescription, signed note, addendum). */
class ClinicalIntegrityException extends RuntimeException {}
