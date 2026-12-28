<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use DateMalformedStringException;
use DateTimeImmutable;

/**
 * Reads times such as "2026-12-28T00:00:03+00:00".
 *
 * @internal
 */
final readonly class IsoTime
{
    /**
     * Without a time zone it gives null, because it could be hours off.
     */
    public static function parse(?string $text): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,9})?(?:Z|[+-]\d\d:\d\d)$/D', $text ?? '') !== 1) {
            return null;
        }

        try {
            return new DateTimeImmutable($text);
        } catch (DateMalformedStringException) {
            // It looked like a time, but there is no such day or hour.
            return null;
        }
    }
}
