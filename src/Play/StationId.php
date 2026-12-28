<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;

/**
 * Checks your own ID for a station. It is looked up as it is, so spaces around it would hide its plays.
 *
 * @internal
 */
final readonly class StationId
{
    private const int LONGEST = 190;

    /**
     * @throws InvalidArgumentException
     */
    public static function check(string $station): string
    {
        $isUsable = $station !== ''
            && trim($station) === $station
            && mb_check_encoding($station, 'UTF-8')
            && mb_strlen($station) <= self::LONGEST
            && ! str_contains($station, "\0");

        return $isUsable ? $station : throw new InvalidArgumentException('The station must be text of 1 to ' . self::LONGEST . ' characters, without spaces around it.');
    }
}
