<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Database;

use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Tests\SqlPlayStorageTestCase;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Test;

/**
 * Needs an empty PostgreSQL database: set TEST_PGSQL_DSN, such as "pgsql:host=127.0.0.1;dbname=playlist",
 * and the USER and PASSWORD that go with it.
 */
final class PgsqlPlayStorageTest extends SqlPlayStorageTestCase
{
    #[Test]
    public function it_reads_times_whatever_the_connection_shows(): void
    {
        $this->pdo->exec("SET datestyle = 'SQL, DMY'");
        $startedAt = new DateTimeImmutable('2026-05-04 12:00:00.125 UTC');
        new PlaylistHistory($this->storage)->record(new PlayReport('wxyz', 'test', 'A - One', startedAt: $startedAt));

        self::assertEquals($startedAt, $this->storage->latest('wxyz')?->startedAt);
    }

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
