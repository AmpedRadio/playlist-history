<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\PlaylistHistory\Tests\SqlPlayStorageTestCase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class SqlitePlayStorageTest extends SqlPlayStorageTestCase
{
    private string $path = '';

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->path);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['plays; DROP TABLE users'])]
    public function it_refuses_a_prefix_that_is_not_a_plain_word(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SqlPlayStorage($this->pdo, $prefix);
    }

    #[Test]
    public function it_refuses_a_connection_that_hides_errors(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SqlPlayStorage(new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]));
    }

    #[Override]
    protected function connection(): array
    {
        if ($this->path === '') {
            $this->path = (string) tempnam(sys_get_temp_dir(), 'plays');
        }

        return ["sqlite:{$this->path}", '', ''];
    }
}
