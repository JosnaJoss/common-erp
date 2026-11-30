<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Safety safeguard: strictly prevent automated tests from running against the active development database 'common_erp'
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDb === 'common_erp' && env('ALLOW_TESTS_ON_DEV_DB') !== 'true') {
            throw new \RuntimeException(
                "CRITICAL DATABASE SAFETY VIOLATION: Automated tests are blocked from connecting to the active development database 'common_erp'. " .
                "Tests must connect to an isolated test database (e.g. 'common_erp_testing'). Current DB: {$activeDb}. Aborting."
            );
        }

        if ($activeDb !== 'common_erp_testing' && env('ALLOW_TESTS_ON_DEV_DB') !== 'true') {
            throw new \RuntimeException(
                "CRITICAL DATABASE SAFETY VIOLATION: Automated tests must run exclusively on 'common_erp_testing'. " .
                "Current database connection is '{$activeDb}'. Aborting."
            );
        }
    }
}
