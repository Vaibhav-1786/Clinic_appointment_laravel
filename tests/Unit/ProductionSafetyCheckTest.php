<?php

namespace Tests\Unit;

use App\Support\ProductionSafetyCheck;
use RuntimeException;
use Tests\TestCase;

class ProductionSafetyCheckTest extends TestCase
{
    public function test_it_is_a_no_op_outside_production(): void
    {
        // Debug on, insecure cookie, in local/testing/staging: must not throw.
        ProductionSafetyCheck::assert('local', true, false);
        ProductionSafetyCheck::assert('testing', true, null);
        ProductionSafetyCheck::assert('staging', true, false);
        $this->addToAssertionCount(3);
    }

    public function test_it_passes_in_production_with_a_safe_configuration(): void
    {
        ProductionSafetyCheck::assert('production', false, true);
        $this->addToAssertionCount(1);
    }

    public function test_it_refuses_production_with_debug_on(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG is true in production');
        ProductionSafetyCheck::assert('production', true, true);
    }

    public function test_it_refuses_production_with_an_insecure_session_cookie(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SESSION_SECURE_COOKIE is not explicitly true in production');
        ProductionSafetyCheck::assert('production', false, false);
    }

    public function test_it_refuses_production_when_the_secure_cookie_flag_is_unset(): void
    {
        // env('SESSION_SECURE_COOKIE') being unset resolves to null, not true - must still refuse.
        $this->expectException(RuntimeException::class);
        ProductionSafetyCheck::assert('production', false, null);
    }

    public function test_it_lists_both_violations_when_both_are_present(): void
    {
        try {
            ProductionSafetyCheck::assert('production', true, false);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('APP_DEBUG is true in production', $e->getMessage());
            $this->assertStringContainsString('SESSION_SECURE_COOKIE is not explicitly true in production', $e->getMessage());
        }
    }
}
