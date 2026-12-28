<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

/**
 * What became of a report: a new play, or one that was already there.
 */
final readonly class RecordedPlay
{
    /**
     * @param bool $isNew False when the report was about a play that was already there.
     */
    public function __construct(
        public Play $play,
        public bool $isNew,
    ) {}
}
