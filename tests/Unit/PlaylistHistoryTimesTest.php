<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\UnusableTimeException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What happens when sources send times that overlap, are missing or cannot be right.
 */
final class PlaylistHistoryTimesTest extends TestCase
{
    private FakeClock $clock;

    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:00');
        $this->history = new PlaylistHistory(new MemoryPlayStorage(), new HistoryConfig(), clock: $this->clock);
    }

    #[Test]
    public function it_knows_items_with_the_same_start_again(): void
    {
        for ($round = 0; $round < 3; $round++) {
            foreach (['A - Ident', 'B - Promo', 'C - Song'] as $title) {
                $this->report('12:10:00', $title, startedAt: '12:00:00', isPast: true);
            }
        }

        self::assertSame(['A - Ident', 'B - Promo', 'C - Song'], array_column($this->all(), 0));
    }

    #[Test]
    public function it_refuses_more_than_a_few_items_with_the_same_start(): void
    {
        $refused = 0;

        for ($number = 0; $number < 30; $number++) {
            try {
                $this->report('12:10:00', "A - Song {$number}", startedAt: '12:00:00', isPast: true);
            } catch (UnusableTimeException) {
                $refused++;
            }
        }

        self::assertSame(10, $refused);
        self::assertCount(20, $this->all());
    }

    #[Test]
    public function it_knows_short_items_again_when_the_clock_of_another_source_differs(): void
    {
        foreach (['one' => 0, 'two' => 12] as $source => $offset) {
            foreach (['A - One' => 0, 'B - Two' => 5, 'C - Three' => 10] as $title => $second) {
                $this->report('12:10:00', $title, startedAt: sprintf('12:00:%02d', $second + $offset), isPast: true, source: $source);
            }
        }

        self::assertSame(['A - One', 'B - Two', 'C - Three'], array_column($this->all(), 0));
    }

    #[Test]
    #[TestWith([200.0], 'with a length')]
    #[TestWith([null], 'without a length')]
    public function it_keeps_one_play_when_a_source_names_one_item_for_days(?float $duration): void
    {
        $new = 0;

        for ($minutes = 0; $minutes <= 2 * 24 * 60; $minutes += 5) {
            $new += (int) $this->report("12:00:00 +{$minutes} minutes", 'A - One', duration: $duration)->isNew;
        }

        self::assertSame(1, $new);
        self::assertNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    public function it_stops_showing_an_item_that_a_source_keeps_naming_after_its_length(): void
    {
        for ($minutes = 0; $minutes <= 18; $minutes++) {
            $this->report("12:00:00 +{$minutes} minutes", 'A - One', duration: 180.0);
        }

        self::assertNotNull($this->history->nowPlaying('wxyz'));
        $this->report('12:18:30', 'A - One', duration: 180.0);
        self::assertNull($this->history->nowPlaying('wxyz'));

        $this->report('12:30:00', 'B - Two');
        self::assertSame(['A - One', '12:00:00', '12:03:00'], $this->all()[0]);
    }

    #[Test]
    public function it_adds_another_item_when_an_id_is_used_again_the_same_day(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00', id: '1');

        self::assertTrue($this->report('15:00:00', 'B - Two', startedAt: '15:00:00', id: '1')->isNew);
        self::assertTrue($this->report('18:00:00', 'C - Three', id: '1')->isNew);
        self::assertSame(['A - One', 'B - Two', 'C - Three'], array_column($this->all(), 0));
    }

    #[Test]
    public function it_still_knows_an_id_when_the_source_corrects_the_name(): void
    {
        $this->report('12:00:00', 'A - Wrnog', startedAt: '12:00:00', id: '1');

        self::assertFalse($this->report('12:01:00', 'A - Wrong', startedAt: '12:00:00', id: '1')->isNew);
        self::assertFalse($this->report('12:02:00', 'A - Right', id: '1')->isNew);
    }

    #[Test]
    public function it_never_lets_plays_overlap(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00', endedAt: '12:05:00');
        $this->report('12:02:00', 'B - Two', startedAt: '12:02:00');
        self::assertSame(['A - One', '12:00:00', '12:02:00'], $this->all()[0]);
        self::assertTrue($this->history->recent('wxyz')[1]->endIsEstimated);

        // The end is also too late when it is sent again, or comes in after the next item.
        $this->report('12:06:00', 'A - One', startedAt: '12:00:00', endedAt: '12:05:00', isPast: true);
        $this->report('12:06:00', 'C - Before', startedAt: '11:58:00', endedAt: '12:01:00', isPast: true);
        self::assertSame([['C - Before', '11:58:00', '12:00:00'], ['A - One', '12:00:00', '12:02:00'], ['B - Two', '12:02:00', null]], $this->all());
    }

    #[Test]
    public function it_stops_an_item_before_its_reported_end(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00', endedAt: '12:05:00');
        $this->clock->set('12:02:00');

        self::assertNotNull($this->history->stop('wxyz'));
        self::assertNull($this->history->nowPlaying('wxyz'));
        self::assertSame(['A - One', '12:00:00', '12:02:00'], $this->all()[0]);
        self::assertNull($this->history->stop('wxyz'));
    }

    #[Test]
    #[TestWith([200.0, '12:03:20'], 'with a length')]
    #[TestWith([null, '12:02:00'], 'without a length')]
    public function it_does_not_count_a_silence_when_the_source_stops_much_later(?float $duration, string $end): void
    {
        $this->report('12:00:00', 'A - One', duration: $duration);
        $this->report('12:02:00', 'A - One', duration: $duration);
        $this->clock->set('20:00:00');
        $this->history->stop('wxyz');

        self::assertSame(['A - One', '12:00:00', $end], $this->all()[0]);
        self::assertTrue($this->history->recent('wxyz')[0]->endIsEstimated);
    }

    #[Test]
    public function it_does_not_count_a_silence_before_the_next_item(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:03:00', 'A - One');
        $this->report('20:00:00', 'B - Two');

        self::assertSame(['A - One', '12:00:00', '12:03:00'], $this->all()[0]);

        // One that was named only once ends when it is no longer shown as playing.
        $this->report('23:00:00', 'C - Three');
        self::assertSame(['B - Two', '20:00:00', '20:15:00'], $this->all()[1]);
    }

    #[Test]
    public function it_ignores_a_stop_from_before_the_item_that_is_playing(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00');

        self::assertNull($this->history->stop('wxyz', new DateTimeImmutable('2026-12-27 11:59:00 UTC')));
        self::assertNotNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    #[TestWith(['13:00:00'], 'in the future')]
    #[TestWith([null], 'missing')]
    public function it_refuses_a_past_item_without_a_usable_start(?string $startedAt): void
    {
        $this->report('12:00:00', 'A - Now');

        try {
            $this->report('12:00:10', 'B - Old', startedAt: $startedAt, isPast: true);
            self::fail('The item was saved.');
        } catch (UnusableTimeException) {
            self::assertSame(['A - Now'], array_column($this->all(), 0));
            self::assertSame('Now', $this->history->nowPlaying('wxyz')?->title);
        }
    }

    #[Test]
    public function it_keeps_what_is_playing_when_the_history_comes_in_oldest_first(): void
    {
        $this->report('12:01:10', 'A - One');
        $this->report('12:01:12', 'B - Ident', startedAt: '12:00:00', isPast: true);
        $this->report('12:01:12', 'A - One', startedAt: '12:01:00', isPast: true);

        self::assertSame([['B - Ident', '12:00:00', '12:01:00'], ['A - One', '12:01:00', null]], $this->all());
        self::assertSame('One', $this->history->nowPlaying('wxyz')?->title);
    }

    private function report(
        string $now,
        string $title,
        ?string $startedAt = null,
        ?string $endedAt = null,
        ?float $duration = null,
        ?string $id = null,
        bool $isPast = false,
        string $source = 'test',
    ): RecordedPlay {
        $this->clock->set($now);

        return $this->history->record(new PlayReport(
            station: 'wxyz',
            source: $source,
            title: $title,
            startedAt: $startedAt === null ? null : new DateTimeImmutable("2026-12-27 {$startedAt} UTC"),
            endedAt: $endedAt === null ? null : new DateTimeImmutable("2026-12-27 {$endedAt} UTC"),
            duration: $duration,
            sourcePlayId: $id,
            isPast: $isPast,
        ));
    }

    /**
     * @return list<array{string, string, string|null}> The name, start and end, the oldest first.
     */
    private function all(): array
    {
        return array_map(
            static fn(Play $play): array => ["{$play->artist} - {$play->title}", $play->startedAt->format('H:i:s'), $play->endedAt?->format('H:i:s')],
            array_reverse($this->history->search(new PlayQuery('wxyz', types: ItemType::cases()))->plays),
        );
    }
}
