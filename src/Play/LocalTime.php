<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns the times of plays into those of the station, and its days into times to search with.
 *
 * Plays are always saved in UTC. A day can have 23 or 25 hours when the clock changes, so do not add 24 hours yourself.
 */
final readonly class LocalTime
{
    public function __construct(
        public DateTimeZone $timeZone,
    ) {}

    /**
     * The same moment on the station's own clock.
     */
    public function of(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone($this->timeZone);
    }

    /**
     * @param string $date Such as "2026-12-27".
     *
     * @throws InvalidArgumentException when it is not a date
     */
    public function day(string $date): Period
    {
        return $this->days($date, $date);
    }

    /**
     * @param string $first Such as "2026-12-01".
     * @param string $last This day is included, such as "2026-12-31".
     *
     * @throws InvalidArgumentException when one is not a date, or the last is before the first
     */
    public function days(string $first, string $last): Period
    {
        $firstDay = $this->date($first);
        $lastDay = $this->date($last);

        if ($lastDay < $firstDay) {
            throw new InvalidArgumentException('The last day is before the first.');
        }

        return new Period($this->startOf($firstDay), $this->startOf($lastDay->modify('+1 day')));
    }

    /**
     * The date alone, in UTC, where every day has 24 hours.
     */
    private function date(string $date): DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        // PHP turns February 31 into March 3.
        if ($day === false || $day->format('Y-m-d') !== $date || $date < '1001' || $date >= '9999') {
            throw new InvalidArgumentException('A day must be a date from the year 1001 to 9998, such as "2026-12-27".');
        }

        return $day;
    }

    private function startOf(DateTimeImmutable $day): DateTimeImmutable
    {
        return UtcTime::from(new DateTimeImmutable($day->format('Y-m-d') . ' 00:00:00', $this->timeZone));
    }
}
