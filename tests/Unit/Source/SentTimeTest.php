<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Source\SentTime;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SentTimeTest extends TestCase
{
    #[Test]
    #[TestWith(['2026-12-28T12:00:00Z'])]
    #[TestWith(['2026-12-28 13:00:00 +0100'])]
    #[TestWith(['2026-12-28 13:00:00 +01:00'])]
    #[TestWith(['2026-12-28 13:00:00+01:00'])]
    #[TestWith(['1798459200'])]
    #[TestWith(['1798459200000'])]
    public function it_reads_times_with_a_zone(string $text): void
    {
        self::assertSame(1_798_459_200, SentTime::parse($text)?->getTimestamp());
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['2026-12-28 13:00:00'])]
    #[TestWith(['2026-12-28 +0100'])]
    #[TestWith(['2026-12-28 13:00:00 +0100 +0100'])]
    #[TestWith(['2026-12-28 13:00:00 CET'])]
    public function it_does_not_guess(?string $text): void
    {
        self::assertNull(SentTime::parse($text));
    }

    #[Test]
    public function it_uses_the_given_zone_only_when_there_is_none(): void
    {
        $zone = new DateTimeZone('Europe/Berlin');

        self::assertSame(1_798_459_200, SentTime::parse('2026-12-28 13:00:00', $zone)?->getTimestamp());
        self::assertSame(1_798_459_200, SentTime::parse('2026-12-28 12:00:00 +0000', $zone)?->getTimestamp());
    }
}
