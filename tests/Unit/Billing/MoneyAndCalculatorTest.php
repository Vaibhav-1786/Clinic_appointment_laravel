<?php

namespace Tests\Unit\Billing;

use App\Services\Billing\BillingException;
use App\Services\Billing\InvoiceCalculator;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyAndCalculatorTest extends TestCase
{
    private function line(string $price, int $qty = 1, bool $exempt = true, string $rate = '0'): array
    {
        return ['quantity' => $qty, 'unit_price' => $price, 'is_exempt' => $exempt, 'rate_percent' => $rate];
    }

    private function calc(array $lines, string $dt = 'NONE', string $dv = '0', string $supply = 'INTRA', bool $gst = true): array
    {
        return (new InvoiceCalculator)->calculate($lines, $dt, $dv, $supply, $gst);
    }

    public function test_money_parses_strictly_and_never_uses_floats(): void
    {
        $this->assertSame(12345, Money::toPaise('123.45'));
        $this->assertSame(10050, Money::toPaise('100.5'));
        $this->assertSame(100, Money::toPaise(1));
        $this->assertSame('0.30', Money::fromPaise(Money::toPaise('0.10') + Money::toPaise('0.20')));   // the classic float trap
        foreach (['1e3', '1.234', 'abc', '', '12,5', '1.', '.5x'] as $bad) {
            try {
                Money::toPaise($bad);
                $this->fail("accepted [$bad]");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_indian_digit_grouping(): void
    {
        $this->assertSame('₹12,34,567.50', Money::format('1234567.5'));
        $this->assertSame('₹999.00', Money::format('999'));
        $this->assertSame('₹1,000.00', Money::format('1000'));
        $this->assertSame('₹0.05', Money::format('0.05'));
    }

    public function test_half_up_rounding(): void
    {
        $this->assertSame(167, Money::mulBp(3333, 500));   // 166.65 paise -> 167
        $this->assertSame(167, Money::mulBp(3330, 500));   // exactly 166.5 paise -> rounds UP (half-up)
        $this->assertSame(166, Money::mulBp(3329, 500));   // 166.45 paise -> 166
    }

    public function test_plain_totals_without_discount_or_tax(): void
    {
        $r = $this->calc([1 => $this->line('500.00'), 2 => $this->line('200.00', 2)]);
        $this->assertSame('900.00', $r['totals']['subtotal']);
        $this->assertSame('900.00', $r['totals']['total_amount']);
        $this->assertSame('0.00', $r['totals']['tax_gst']);
    }

    public function test_the_illustrative_example_with_a_fixed_discount_and_a_taxable_line(): void
    {
        $r = $this->calc([1 => $this->line('500.00'), 2 => $this->line('200.00', 1, false, '5')], 'FIXED', '50');
        $t = $r['totals'];
        $this->assertSame('700.00', $t['subtotal']);
        $this->assertSame('50.00', $t['discount']);
        $this->assertSame('35.71', $r['lines'][1]['discount_allocated']);     // proportional split, largest remainder: 35.71 + 14.29 == 50.00
        $this->assertSame('14.29', $r['lines'][2]['discount_allocated']);
        $this->assertSame('185.71', $t['taxable_amount']);                    // 200.00 - 14.29
        $this->assertSame('9.29', $t['tax_gst']);                             // 5% of 185.71 = 9.2855 -> 9.29 (half-up)
        $this->assertSame('4.65', $t['tax_cgst']);                            // odd paisa goes to CGST
        $this->assertSame('4.64', $t['tax_sgst']);
        $this->assertSame('659.29', $t['total_amount']);                      // 700 - 50 + 9.29
    }

    public function test_discount_shares_always_add_up_to_the_discount(): void
    {
        foreach ([['0.01', '0.01', '0.01'], ['33.33', '33.33', '33.34'], ['1.00', '2.00', '3.00']] as $prices) {
            $lines = [];
            foreach ($prices as $i => $p) {
                $lines[$i] = $this->line($p);
            }
            $r = $this->calc($lines, 'FIXED', '0.02');
            $sum = array_sum(array_map(fn ($l) => Money::toPaise($l['discount_allocated']), $r['lines']));
            $this->assertSame(2, $sum);
        }
    }

    public function test_percentage_discount_and_inter_state_igst(): void
    {
        $r = $this->calc([1 => $this->line('1000.00', 1, false, '12')], 'PERCENT', '10', 'INTER');
        $this->assertSame('100.00', $r['totals']['discount']);
        $this->assertSame('108.00', $r['totals']['tax_igst']);
        $this->assertSame('0.00', $r['totals']['tax_cgst']);
        $this->assertSame('1008.00', $r['totals']['total_amount']);
    }

    public function test_odd_paisa_goes_to_cgst_and_components_sum_to_total_tax(): void
    {
        $r = $this->calc([1 => $this->line('33.33', 1, false, '5')]);
        $this->assertSame('1.67', $r['totals']['tax_gst']);
        $this->assertSame('0.84', $r['totals']['tax_cgst']);
        $this->assertSame('0.83', $r['totals']['tax_sgst']);
    }

    public function test_exempt_lines_attract_no_tax_and_gst_off_overrides_categories(): void
    {
        $r = $this->calc([1 => $this->line('500.00', 1, true, '18')]);
        $this->assertSame('0.00', $r['totals']['tax_gst']);
        $this->assertSame('500.00', $r['totals']['exempt_amount']);
        $off = $this->calc([1 => $this->line('500.00', 1, false, '18')], 'NONE', '0', 'INTRA', false);
        $this->assertSame('0.00', $off['totals']['tax_gst']);
        $this->assertSame('500.00', $off['totals']['total_amount']);
    }

    public function test_calculation_is_deterministic(): void
    {
        $in = [1 => $this->line('19.99', 3, false, '12'), 2 => $this->line('7.77', 2)];
        $this->assertSame($this->calc($in, 'PERCENT', '7.5'), $this->calc($in, 'PERCENT', '7.5'));
    }

    public function test_invalid_discounts_and_lines_are_rejected(): void
    {
        $cases = [
            fn () => $this->calc([1 => $this->line('100.00')], 'FIXED', '100.01'),
            fn () => $this->calc([1 => $this->line('100.00')], 'FIXED', '-5'),
            fn () => $this->calc([1 => $this->line('100.00')], 'PERCENT', '100.01'),
            fn () => $this->calc([1 => $this->line('100.00', 0)]),
            fn () => $this->calc([1 => $this->line('-1.00')]),
            fn () => $this->calc([1 => $this->line('100.00')], 'FIXED', '1e2'),
        ];
        foreach ($cases as $i => $c) {
            try {
                $c();
                $this->fail("case $i was accepted");
            } catch (BillingException|\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_hundred_percent_discount_gives_a_zero_total(): void
    {
        $r = $this->calc([1 => $this->line('250.00', 1, false, '5')], 'PERCENT', '100');
        $this->assertSame('0.00', $r['totals']['total_amount']);
        $this->assertSame('0.00', $r['totals']['tax_gst']);
    }
}
