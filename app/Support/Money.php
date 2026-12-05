<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is handled as INTEGER PAISE inside calculations (never float). Conversions go through strict decimal-string parsing,
 * so "0.1 + 0.2" style errors cannot occur and no BCMath extension is needed.
 * Rounding policy: HALF-UP to the nearest paisa, applied once per invoice line and per tax component (see InvoiceCalculator).
 */
final class Money
{
    /** "1234.5" / "1234.50" / 1234 -> 123450. Rejects floats, exponents, more than 2 decimals, and anything non-numeric. */
    public static function toPaise(string|int|null $value): int
    {
        $s = trim((string) ($value ?? '0'));
        if (! preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new InvalidArgumentException('Invalid money amount.');
        }
        $paise = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$paise : $paise;
    }

    public static function fromPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $a = abs($paise);

        return sprintf('%s%d.%02d', $sign, intdiv($a, 100), $a % 100);
    }

    /** "12.5" percent -> 1250 basis points (1 bp = 0.01%). */
    public static function percentToBp(string|int|null $percent): int
    {
        $s = trim((string) ($percent ?? '0'));
        if (! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new InvalidArgumentException('Invalid percentage.');
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** paise x basis-points / 10000, rounded HALF-UP (non-negative inputs). */
    public static function mulBp(int $paise, int $bp): int
    {
        return intdiv($paise * $bp + 5000, 10000);
    }

    /** Display only: Indian digit grouping, e.g. 1234567.5 -> "₹12,34,567.50". */
    public static function format(string|int|null $value): string
    {
        $p = self::toPaise($value);
        $neg = $p < 0;
        $rupees = (string) intdiv(abs($p), 100);
        $paise = abs($p) % 100;
        $last3 = substr($rupees, -3);
        $rest = substr($rupees, 0, -3);
        if ($rest !== '') {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $last3 = $rest.','.$last3;
        }

        return ($neg ? '-' : '').'₹'.$last3.sprintf('.%02d', $paise);
    }
}
