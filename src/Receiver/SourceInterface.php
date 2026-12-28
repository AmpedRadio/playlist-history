<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;

/**
 * A service that has to be asked what a station is playing.
 */
interface SourceInterface
{
    /**
     * @param string $station Your own ID for the station.
     *
     * @throws SourceUnavailableException
     * @throws UnreadableMessageException
     */
    public function latest(string $station): StationUpdate;
}
