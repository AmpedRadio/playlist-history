<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\PlaylistHistory\Testing\PlayStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;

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
