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

        static::assertIsolatedTestDatabase();
    }

    /**
     * Fail-closed test database isolation guard.
     * Unconditionally blocks 'common_erp' and any database other than mysql 'common_erp_testing'.
     * No environment variable override (including ALLOW_TESTS_ON_DEV_DB) is honored.
     */
    public static function assertIsolatedTestDatabase(?string $databaseName = null, ?string $driverName = null): void
    {
        $driverName = $driverName ?? DB::connection()->getDriverName();
        $activeDb = $databaseName ?? DB::connection()->getDatabaseName();

        if ($activeDb === 'common_erp') {
            throw new \RuntimeException(
                "CRITICAL DATABASE SAFETY VIOLATION: Automated tests are strictly blocked from connecting to the active development database 'common_erp'. " .
                "No override or environment variable can permit tests on 'common_erp'. Current DB: {$activeDb}. Aborting."
            );
        }

        if ($driverName !== 'mysql' || $activeDb !== 'common_erp_testing') {
            throw new \RuntimeException(
                "CRITICAL DATABASE SAFETY VIOLATION: Automated tests must run exclusively on mysql database 'common_erp_testing'. " .
                "Current driver: '{$driverName}', Current database connection: '{$activeDb}'. Aborting."
            );
        }
    }
}
