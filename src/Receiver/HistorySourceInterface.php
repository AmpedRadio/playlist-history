<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Play\PlayReport;

/**
 * A source that needs another request for what was played before. It is only asked when a new item starts.
 */
interface HistorySourceInterface extends SourceInterface
{
    /**
     * @param string $station Your own ID for the station.
     *
     * @return list<PlayReport> Each with its start time.
     *
     * @throws SourceUnavailableException
     * @throws UnreadableMessageException
     * @throws InvalidArgumentException when the station ID cannot be used
     */
    public function history(string $station): array;
}
