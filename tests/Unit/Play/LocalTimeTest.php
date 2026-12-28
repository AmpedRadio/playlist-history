<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Play;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\LocalTime;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LocalTimeTest extends TestCase
{
    #[Test]
    public function it_shows_the_time_of_the_station(): void
    {
        $time = new LocalTime(new DateTimeZone('America/Chicago'))->of(new DateTimeImmutable('2026-12-27 03:30:00 UTC'));

        self::assertSame('2026-12-26 21:30:00 -06:00', $time->format('Y-m-d H:i:s P'));
    }

    #[Test]
    #[TestWith(['UTC', '2026-12-27', '2026-12-27 00:00', '2026-12-28 00:00'])]
    #[TestWith(['America/Chicago', '2026-12-27', '2026-12-27 06:00', '2026-12-28 06:00'])]
    #[TestWith(['Asia/Kolkata', '2026-12-27', '2026-12-26 18:30', '2026-12-27 18:30'])]
    #[TestWith(['+02:00', '2026-12-31', '2026-12-30 22:00', '2026-12-31 22:00'])]
    #[TestWith(['America/Chicago', '2026-03-08', '2026-03-08 06:00', '2026-03-09 05:00'], '23 hours')]
    #[TestWith(['America/Chicago', '2026-11-01', '2026-11-01 05:00', '2026-11-02 06:00'], '25 hours')]
    #[TestWith(['America/Havana', '2025-11-02', '2025-11-02 04:00', '2025-11-03 05:00'], 'midnight happens twice')]
    #[TestWith(['America/Havana', '2025-03-09', '2025-03-09 05:00', '2025-03-10 04:00'], 'midnight does not happen')]
    public function it_knows_when_a_day_starts_and_ends(string $timeZone, string $date, string $from, string $until): void
    {
        $day = new LocalTime(new DateTimeZone($timeZone))->day($date);

        self::assertSame([$from, $until], [$day->from->format('Y-m-d H:i'), $day->until->format('Y-m-d H:i')]);
        self::assertSame('UTC', $day->from->getTimezone()->getName());
    }

    #[Test]
    public function it_includes_the_last_day(): void
    {
        $month = new LocalTime(new DateTimeZone('America/Chicago'))->days('2026-03-01', '2026-03-31');

        self::assertSame(['2026-03-01 06:00', '2026-04-01 05:00'], [$month->from->format('Y-m-d H:i'), $month->until->format('Y-m-d H:i')]);
    }

    #[Test]
    #[TestWith(['2026-02-31'])]
    #[TestWith(['2026-2-1'])]
    #[TestWith(['12/27/2026'])]
    #[TestWith(['today'])]
    #[TestWith(['9999-12-31'])]
    #[TestWith(['1000-12-31'])]
    #[TestWith(['0000-01-01'])]
    #[TestWith(["2026-12-27\n"])]
    #[TestWith([''])]
    public function it_refuses_text_that_is_not_a_date(string $date): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LocalTime(new DateTimeZone('UTC'))->day($date);
    }

    #[Test]
    public function it_refuses_a_last_day_before_the_first(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The last day is before the first.');

        new LocalTime(new DateTimeZone('UTC'))->days('2026-12-27', '2026-12-26');
    }
}
