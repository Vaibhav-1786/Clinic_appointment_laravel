<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();   // tests must not depend on a built asset manifest

        // Safety net: RefreshDatabase must never run against a development or production database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against non-test database [{$database}].");
        }
    }

    /**
     * The test app instance is reused between simulated requests, so the session and the
     * already-resolved auth user would leak from one request to the next (real HTTP requests
     * never share them). Call this to emulate "a brand-new request, same browser session".
     */
    protected function freshRequest(bool $newBrowser = false): void
    {
        $this->app['auth']->forgetGuards();
        if ($newBrowser) {
            $this->flushSession();
        }
    }
}
