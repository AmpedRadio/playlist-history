<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\PlaylistHistory\Testing\PlayStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * What has to work in every kind of database.
 */
abstract class SqlPlayStorageTestCase extends PlayStorageTestCase
{
    private const int PROCESSES = 8;

    protected PDO $pdo;

    #[Test]
    public function it_adds_one_play_when_processes_report_it_at_the_same_moment(): void
    {
        $start = (string) (microtime(true) + 0.5);
        $processes = [];

        for ($number = 0; $number < self::PROCESSES; $number++) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/record.php', $start, ...$this->connection()], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes[1], $pipes[2]];
        }

        $new = 0;

        foreach ($processes as [$process, $output, $errors]) {
            $new += (int) stream_get_contents($output);
            self::assertSame('', stream_get_contents($errors));
            self::assertSame(0, proc_close($process));
        }

        // Every process reports the same ten songs.
        self::assertSame(10, $new);
        self::assertCount(10, $this->storage->search(new PlayQuery('wxyz'))->plays);
    }

    #[Test]
    public function it_joins_a_transaction_of_the_app(): void
    {
        $this->pdo->beginTransaction();
        $this->storage->lock('wxyz', static fn(): null => null);
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }

    #[Test]
    public function it_keeps_nothing_of_failed_work_in_a_transaction_of_the_app(): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->storage->lock('wxyz', function (): never {
                new PlaylistHistory($this->storage)->record(new PlayReport('wxyz', 'test', 'A - One'));

                throw new RuntimeException('It failed.');
            });
        } catch (RuntimeException) {
            $this->pdo->commit();
        }

        self::assertNull($this->storage->latest('wxyz'));
    }

    #[Test]
    public function it_sees_what_others_saved_after_the_transaction_of_the_app_began(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            self::markTestSkipped('SQLite refuses to write then, and does not show old rows.');
        }

        $history = new PlaylistHistory($this->storage);
        $first = $history->record(new PlayReport('wxyz', 'test', 'A - One'))->play;
        $other = new PDO(...$this->connection());
        $otherHistory = new PlaylistHistory(new SqlPlayStorage($other, 'test_'));
        $other->beginTransaction();
        $count = $other->prepare('SELECT COUNT(*) FROM test_plays');
        $count->execute();
        self::assertSame('1', (string) $count->fetchColumn());

        $history->record(new PlayReport('wxyz', 'test', 'B - Two'));
        $history->correct($first->id, title: 'Corrected');

        if (str_contains(print_r($this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION), true), 'MariaDB')) {
            // It asks to start the transaction again.
            $this->expectException(StorageException::class);
        }

        self::assertFalse($otherHistory->record(new PlayReport('wxyz', 'test', 'B - Two'))->isNew);
        $otherHistory->hide($first->id);
        $other->commit();
        $play = $this->storage->find($first->id);

        self::assertSame('Corrected', $play?->title);
        self::assertNotNull($play->hiddenAt);
        self::assertCount(1, $history->recent('wxyz'));
    }

    #[Test]
    public function it_refuses_a_connection_that_mixes_up_empty_text_and_missing_values(): void
    {
        $this->pdo->setAttribute(PDO::ATTR_ORACLE_NULLS, PDO::NULL_EMPTY_STRING);
        $this->expectException(InvalidArgumentException::class);

        new SqlPlayStorage($this->pdo);
    }

    #[Test]
    public function it_reports_database_errors_as_its_own(): void
    {
        $this->pdo->exec('DROP TABLE test_plays');
        $this->expectException(StorageException::class);

        $this->storage->latest('wxyz');
    }

    /**
     * What PDO needs to connect to an empty database.
     *
     * @return array{string, string, string} The DSN, user and password.
     */
    abstract protected function connection(): array;

    #[Override]
    protected function createStorage(): PlayStorageInterface
    {
        $this->pdo = new PDO(...$this->connection());
        $storage = new SqlPlayStorage($this->pdo, 'test_');
        $this->pdo->exec('DROP TABLE IF EXISTS test_plays');
        $this->pdo->exec('DROP TABLE IF EXISTS test_stations');

        foreach ($storage->schema() as $statement) {
            $this->pdo->exec($statement);
        }

        return $storage;
    }
}
