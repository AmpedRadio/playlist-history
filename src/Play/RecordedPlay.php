<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

/**
 * What became of a report: a new play, or one that was already there.
 */
final readonly class RecordedPlay
{
    /**
     * @param bool $isNew Look up missing details only when this is true, so that it happens once per play.
     */
    public function __construct(
        public Play $play,
        public bool $isNew,
    ) {}
}
