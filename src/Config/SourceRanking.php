<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Config;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;

/**
 * Which source to believe when several report the same station, such as the studio's own software and the stream.
 *
 * @internal
 */
final readonly class SourceRanking
{
    /** @var array<int> The place of each source, by name. */
    private array $places;

    /**
     * @param list<string> $sources The names of the sources, the best first. All others share the last place.
     *
     * @throws InvalidArgumentException when a source is listed twice
     */
    public function __construct(array $sources = [])
    {
        if (count(array_unique($sources)) !== count($sources)) {
            throw new InvalidArgumentException('A source can only be in a ranking once.');
        }

        $this->places = array_flip($sources);
    }

    public function isBetter(string $source, string $than): bool
    {
        return ($this->places[$source] ?? PHP_INT_MAX) < ($this->places[$than] ?? PHP_INT_MAX);
    }
}
