<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Play\PlayReport;

/**
 * What one message says about a station.
 */
final readonly class StationUpdate
{
    /**
     * @param string $station Your own ID for the station.
     * @param PlayReport|null $current What is playing, or null when the message does not say.
     * @param list<PlayReport> $past What was played before, for as far as the message says. Each has its start time.
     * @param bool $isOffAir Whether the message says that the station is not playing anything.
     * @param string|null $source Who says that it is off air. With a source ranking, that is ignored while a better source works.
     */
    public function __construct(
        public string $station,
        public ?PlayReport $current = null,
        public array $past = [],
        public bool $isOffAir = false,
        public ?string $source = null,
    ) {}
}
