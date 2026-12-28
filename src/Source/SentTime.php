<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Reads times in the ways that software writes them: "2026-12-27T12:00:00Z", "2026-12-27 12:00:00",
 * "2026-12-27 13:00:00 +0100" or "1798372800".
 *
 * @internal
 */
final readonly class SentTime
{
    /**
     * @param DateTimeZone|null $timeZone For times without one. Those give null when this is not known, because they could be hours off.
     */
    public static function parse(?string $text, ?DateTimeZone $timeZone = null): ?DateTimeImmutable
    {
        // Seconds since 1970, or milliseconds.
        if (preg_match('/^(\d{9,10})(\d{3})?$/D', $text ?? '', $match) === 1) {
            return new DateTimeImmutable("@{$match[1]}." . ($match[2] ?? '0'));
        }

        $time = preg_replace('/ ([+-]\d\d):?(\d\d)$/D', '$1:$2', $text ?? '') ?? '';
        $time = str_replace(' ', 'T', $time);
        $withZone = IsoTime::parse($time);

        if ($withZone !== null || $timeZone === null || IsoTime::parse("{$time}Z") === null) {
            return $withZone;
        }

        try {
            return new DateTimeImmutable($time, $timeZone);
        } catch (DateMalformedStringException) {
            return null;
        }
    }
}
