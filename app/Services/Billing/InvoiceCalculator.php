<?php

namespace App\Services\Billing;

use App\Support\Money;

/**
 * THE one authoritative invoice-total calculation. Nothing else in the application computes invoice money.
 *
 * ORDER (documented, deterministic, integer paise):
 *   1. line gross      = quantity x unit price
 *   2. subtotal        = sum of line gross
 *   3. discount        = FIXED amount, or PERCENT of subtotal (HALF-UP to the paisa); must not exceed the subtotal
 *   4. discount split  = allocated to lines in proportion to line gross, largest-remainder method (ties -> earlier line),
 *                        so the line shares add up to the discount exactly
 *   5. taxable value   = line gross - its discount share, for lines of a taxable category (exempt lines: 0 tax)
 *   6. tax per line    = taxable value x rate, HALF-UP to the paisa (one rounding per line)
 *   7. CGST/SGST       = intra-state supply: SGST = floor(tax / 2), CGST = tax - SGST (the odd paisa goes to CGST); IGST = 0
 *      IGST            = inter-state supply: IGST = tax; CGST = SGST = 0
 *   8. grand total     = subtotal - discount + total tax.  No whole-rupee round-off is applied.
 * When the clinic has GST disabled, every tax figure is 0 regardless of category.
 * Discount-before-tax follows the usual treatment of a trade discount given at the time of supply; confirm with a tax adviser.
 */
class InvoiceCalculator
{
    /**
     * @param  array<int|string, array{quantity:int|string, unit_price:string, is_exempt:bool, rate_percent:string}>  $lines  keyed by any stable key
     * @return array{lines: array<int|string, array<string,string>>, totals: array<string,string>}
     */
    public function calculate(array $lines, string $discountType, string $discountValue, string $supplyType, bool $gstEnabled): array
    {
        $gross = [];
        foreach ($lines as $k => $l) {
            $qty = (int) $l['quantity'];
            if ($qty < 1 || $qty > 9999) {
                throw new BillingException('Quantity must be between 1 and 9999.');
            }
            $unit = Money::toPaise($l['unit_price']);
            if ($unit < 0 || $unit > 99999999) {
                throw new BillingException('Unit price must be zero or more and below ₹10,00,000.');
            }
            $gross[$k] = $qty * $unit;
        }
        $subtotal = array_sum($gross);
        if ($subtotal > 9999999999) {
            throw new BillingException('Invoice total is too large.');
        }

        $discount = match ($discountType) {
            'FIXED' => Money::toPaise($discountValue),
            'PERCENT' => Money::mulBp($subtotal, Money::percentToBp($discountValue)),
            default => 0,
        };
        if ($discount < 0) {
            throw new BillingException('A discount cannot be negative.');
        }
        if ($discount > $subtotal) {
            throw new BillingException('The discount cannot exceed the invoice amount.');
        }
        if ($discountType === 'PERCENT' && Money::percentToBp($discountValue) > 10000) {
            throw new BillingException('A percentage discount cannot exceed 100%.');
        }

        $share = $this->allocate($gross, $discount, $subtotal);
        $out = [];
        $t = ['taxable' => 0, 'exempt' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
        foreach ($lines as $k => $l) {
            $net = $gross[$k] - $share[$k];
            $exempt = ! $gstEnabled || (bool) $l['is_exempt'];
            $tax = $exempt ? 0 : Money::mulBp($net, Money::percentToBp($l['rate_percent']));
            if ($supplyType === 'INTER') {
                [$cgst, $sgst, $igst] = [0, 0, $tax];
            } else {
                $sgst = intdiv($tax, 2);
                [$cgst, $igst] = [$tax - $sgst, 0];
            }
            $out[$k] = [
                'line_total' => Money::fromPaise($gross[$k]), 'discount_allocated' => Money::fromPaise($share[$k]), 'taxable_amount' => Money::fromPaise($exempt ? 0 : $net),
                'tax_cgst' => Money::fromPaise($cgst), 'tax_sgst' => Money::fromPaise($sgst), 'tax_igst' => Money::fromPaise($igst), 'is_exempt' => $exempt ? '1' : '0',
            ];
            $t['taxable'] += $exempt ? 0 : $net;
            $t['exempt'] += $exempt ? $net : 0;
            $t['cgst'] += $cgst;
            $t['sgst'] += $sgst;
            $t['igst'] += $igst;
        }
        $tax = $t['cgst'] + $t['sgst'] + $t['igst'];

        return ['lines' => $out, 'totals' => [
            'subtotal' => Money::fromPaise($subtotal), 'discount' => Money::fromPaise($discount), 'exempt_amount' => Money::fromPaise($t['exempt']),
            'taxable_amount' => Money::fromPaise($t['taxable']), 'tax_cgst' => Money::fromPaise($t['cgst']), 'tax_sgst' => Money::fromPaise($t['sgst']),
            'tax_igst' => Money::fromPaise($t['igst']), 'tax_gst' => Money::fromPaise($tax), 'total_amount' => Money::fromPaise($subtotal - $discount + $tax),
        ]];
    }

    /** Largest-remainder proportional split of $discount over $gross (sum of shares == $discount, deterministic). */
    private function allocate(array $gross, int $discount, int $subtotal): array
    {
        $shares = array_fill_keys(array_keys($gross), 0);
        if ($discount === 0 || $subtotal === 0) {
            return $shares;
        }
        $rem = [];
        foreach ($gross as $k => $g) {
            $shares[$k] = intdiv($discount * $g, $subtotal);
            $rem[$k] = ($discount * $g) % $subtotal;
        }
        $left = $discount - array_sum($shares);
        $order = array_keys($gross);
        usort($order, fn ($a, $b) => [$rem[$b], $a] <=> [$rem[$a], $b]);   // bigger remainder first, then earlier key
        foreach (array_slice($order, 0, $left) as $k) {
            $shares[$k]++;
        }

        return $shares;
    }
}
