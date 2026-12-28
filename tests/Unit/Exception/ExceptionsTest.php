<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Exception;

use AmpedRadio\PlaylistHistory\Exception\ConnectionException;
use AmpedRadio\PlaylistHistory\Exception\PlaylistHistoryExceptionInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionsTest extends TestCase
{
    #[Test]
    public function they_can_all_be_caught_at_once(): void
    {
        $files = glob(__DIR__ . '/../../../src/Exception/*Exception.php');
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $name = 'AmpedRadio\PlaylistHistory\Exception\\' . basename($file, '.php');

            // This one never leaves the package.
            if ($name !== ConnectionException::class) {
                self::assertTrue(is_subclass_of($name, PlaylistHistoryExceptionInterface::class), $name);
            }
        }
    }
}
