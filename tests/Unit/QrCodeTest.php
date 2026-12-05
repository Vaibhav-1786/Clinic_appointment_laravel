<?php

namespace Tests\Unit;

use App\Support\QrCode;
use PHPUnit\Framework\TestCase;

class QrCodeTest extends TestCase
{
    public function test_matrix_size_follows_the_version_and_function_patterns_are_present(): void
    {
        $m = QrCode::matrix('https://clinic.example.com/d/'.str_repeat('a', 48));
        $n = count($m);
        $this->assertSame(0, ($n - 17) % 4);
        $this->assertGreaterThanOrEqual(21, $n);
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$x, $y]) {       // three finder patterns: dark 7x7 ring + 3x3 core
            for ($i = 0; $i < 7; $i++) {
                $this->assertTrue($m[$y][$x + $i] && $m[$y + 6][$x + $i] && $m[$y + $i][$x] && $m[$y + $i][$x + 6]);
            }
            $this->assertTrue($m[$y + 3][$x + 3]);
        }
        $this->assertTrue($m[$n - 8][8], 'dark module');
    }

    public function test_output_is_deterministic_and_is_a_well_formed_svg(): void
    {
        $a = QrCode::svg('https://example.test/d/abc', 4, '#000000', '#ffffff', 'x<y>"');
        $this->assertSame($a, QrCode::svg('https://example.test/d/abc', 4, '#000000', '#ffffff', 'x<y>"'));
        $this->assertStringStartsWith('<svg ', $a);
        $this->assertStringNotContainsString('x<y>', $a, 'the title is escaped');
        $this->assertNotFalse(simplexml_load_string($a));
    }

    public function test_every_supported_length_encodes_and_oversized_or_empty_input_is_refused(): void
    {
        foreach ([1, 14, 15, 26, 27, 62, 63, 106, 107, 152, 153, 180, 181, 213] as $len) {
            $this->assertGreaterThan(20, count(QrCode::matrix(str_repeat('x', $len))), "len {$len}");
        }
        $this->expectException(\InvalidArgumentException::class);
        QrCode::matrix(str_repeat('x', 214));
    }

    public function test_empty_input_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        QrCode::matrix('');
    }
}
