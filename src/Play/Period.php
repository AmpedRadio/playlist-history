<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use DateTimeImmutable;

/**
 * A stretch of time, to search in. See LocalTime.
 */
final readonly class Period
{
    /**
     * @param DateTimeImmutable $until This moment itself is not part of it.
     */
    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $until,
    ) {}
}
