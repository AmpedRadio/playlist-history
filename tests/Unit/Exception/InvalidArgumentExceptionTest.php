<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Exception;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlaylistHistoryExceptionInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InvalidArgumentExceptionTest extends TestCase
{
    #[Test]
    public function it_can_be_caught_with_everything_else_the_package_throws(): void
    {
        $this->expectException(PlaylistHistoryExceptionInterface::class);

        throw new InvalidArgumentException('The station is empty.');
    }
}
