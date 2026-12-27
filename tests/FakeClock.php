<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class FakeClock implements ClockInterface
{
    private DateTimeImmutable $time;

    public function __construct(string $time)
    {
        $this->time = new DateTimeImmutable("2026-12-27 {$time} UTC");
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->time;
    }

    public function set(string $time): void
    {
        $this->time = new DateTimeImmutable("2026-12-27 {$time} UTC");
    }
}
