<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Play;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlayReportTest extends TestCase
{
    #[Test]
    #[TestWith([null, 'Santana - Smooth', 'Santana', 'Smooth'])]
    #[TestWith([null, 'Santana - Smooth (Remix)', 'Santana', 'Smooth (Remix)'])]
    #[TestWith([null, 'Santana - Smooth - 2011 Remaster', 'Santana', 'Smooth - 2011 Remaster'])]
    #[TestWith([null, 'Smooth - Live', null, 'Smooth - Live'])]
    #[TestWith([null, 'Morning Show', null, 'Morning Show'])]
    #[TestWith(['Santana', 'Smooth - Part 2', 'Santana', 'Smooth - Part 2'])]
    #[TestWith([" Bj\xF6rk ", "Jóga\0", 'Björk', 'Jóga'])]
    public function it_splits_and_cleans_names(?string $artist, string $title, ?string $expectedArtist, string $expectedTitle): void
    {
        $report = new PlayReport('wxyz', 'test', $title, $artist);

        self::assertSame([$expectedArtist, $expectedTitle], [$report->artist, $report->title]);
    }

    #[Test]
    public function it_keeps_what_was_sent(): void
    {
        $report = new PlayReport('wxyz', 'test', 'SANTANA - Smooth');

        self::assertSame(['', 'SANTANA - Smooth'], [$report->originalArtist, $report->originalTitle]);
    }

    #[Test]
    public function it_leaves_out_details_that_cannot_be_right(): void
    {
        $report = new PlayReport(
            'wxyz',
            'test',
            str_repeat('é', 1000),
            startedAt: new DateTimeImmutable('1970-01-01 UTC'),
            duration: NAN,
            isrc: 'none',
            payload: str_repeat('x', 250_001),
        );

        self::assertSame(500, mb_strlen($report->title));
        self::assertSame([null, null, null, null], [$report->startedAt, $report->duration, $report->isrc, $report->payload]);
        self::assertNull(new PlayReport('wxyz', 'test', 'Song', duration: -1.0)->duration);
        self::assertSame('a?', new PlayReport('wxyz', 'test', 'Song', payload: "a\xFF\0")->payload);
    }

    #[Test]
    #[TestWith(["a\0b"])]
    #[TestWith(["a\xFF"])]
    #[TestWith(['too long'])]
    public function it_leaves_out_an_id_that_can_not_be_saved(string $id): void
    {
        $id = $id === 'too long' ? str_repeat('é', 191) : $id;
        $report = new PlayReport('wxyz', 'test', 'Song', sourcePlayId: $id, sourceTrackId: $id);

        self::assertSame([null, null], [$report->sourcePlayId, $report->sourceTrackId]);
        self::assertSame(str_repeat('é', 190), new PlayReport('wxyz', 'test', 'Song', sourceTrackId: str_repeat('é', 190))->sourceTrackId);
    }

    #[Test]
    #[TestWith([604_800.0, 604_800.0])]
    #[TestWith([604_801.0, null])]
    public function it_believes_a_length_of_up_to_a_week(float $duration, ?float $expected): void
    {
        self::assertSame($expected, new PlayReport('wxyz', 'test', 'Song', duration: $duration)->duration);
    }

    #[Test]
    #[TestWith(['9000-06-01', false])]
    #[TestWith(['9001-06-01', true])]
    public function it_leaves_out_a_year_that_databases_cannot_save(string $day, bool $isLeftOut): void
    {
        self::assertSame($isLeftOut, new PlayReport('wxyz', 'test', 'Song', startedAt: new DateTimeImmutable("{$day} UTC"))->startedAt === null);
    }

    #[Test]
    #[TestWith(['', 'test', 'Song'])]
    #[TestWith(['wxyz', ' ', 'Song'])]
    #[TestWith(['wxyz', 'test', " \0"])]
    #[TestWith(["wx\xFFyz", 'test', 'Song'])]
    #[TestWith([' wxyz', 'test', 'Song'])]
    public function it_needs_a_station_a_source_and_a_title(string $station, string $source, string $title): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PlayReport($station, $source, $title);
    }
}
