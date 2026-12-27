<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Database;

use AmpedRadio\PlaylistHistory\Tests\SqlPlayStorageTestCase;
use Override;

/**
 * Needs an empty PostgreSQL database: set TEST_PGSQL_DSN, such as "pgsql:host=127.0.0.1;dbname=playlist",
 * and the USER and PASSWORD that go with it.
 */
final class PgsqlPlayStorageTest extends SqlPlayStorageTestCase
{
    #[Override]
    protected function connection(): array
    {
        $dsn = (string) getenv('TEST_PGSQL_DSN');

        if ($dsn === '') {
            self::markTestSkipped('TEST_PGSQL_DSN is not set.');
        }

        return [$dsn, (string) getenv('TEST_PGSQL_USER'), (string) getenv('TEST_PGSQL_PASSWORD')];
    }
}
