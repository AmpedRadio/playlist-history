<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Two sources report one station: the studio, which is the best, and the stream.
 */
final class PlaylistHistorySourcesTest extends TestCase
{
    private FakeClock $clock;

    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:00');
        $this->history = $this->historyWith(new HistoryConfig(sourceRanking: ['studio', 'stream']));
    }

    #[Test]
    public function it_does_not_add_what_a_backup_calls_it(): void
    {
        $this->report('12:00:00', 'studio', 'A - One', duration: 240.0);
        $ignored = $this->report('12:00:20', 'stream', 'A feat. B - One (Radio Edit)');
        $this->report('12:02:00', 'stream', 'You are listening to WXYZ');
        $this->report('12:04:00', 'studio', 'C - Two', duration: 200.0);

        self::assertSame([false, 'One'], [$ignored->isNew, $ignored->play->title]);
        self::assertSame(['12:04:00 studio C - Two', '12:00:00 studio A - One'], $this->list());
    }

    #[Test]
    public function it_fills_in_details_from_a_backup(): void
    {
        $this->report('12:00:00', 'studio', 'A - One');
        $play = $this->report('12:00:20', 'stream', 'A - One', album: 'Album')->play;

        self::assertSame(['studio', 'Album'], [$play->source, $play->album]);
    }

    #[Test]
    public function it_does_not_let_a_backup_hide_or_end_what_the_best_source_plays(): void
    {
        $this->report('12:00:00', 'studio', 'A - One');
        $this->clock->set('12:00:20');
        $play = $this->history->record(new PlayReport(
            station: 'wxyz',
            source: 'stream',
            title: 'A - One',
            type: ItemType::Ad,
            startedAt: new DateTimeImmutable('2026-12-27 11:50:00 UTC'),
            endedAt: new DateTimeImmutable('2026-12-27 12:00:10 UTC'),
            duration: 1.0,
            category: 'SPOT',
        ))->play;

        self::assertSame(
            [ItemType::Unknown, '12:00:00', null, null, null],
            [$play->type, $play->startedAt->format('H:i:s'), $play->endedAt, $play->duration, $play->category],
        );
        self::assertSame('One', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    #[TestWith(['12:05:59', 240.0, false], 'soon after its end')]
    #[TestWith(['12:06:01', 240.0, true], 'long after its end')]
    #[TestWith(['12:06:01', null, false], 'the end is not known')]
    #[TestWith(['12:15:01', null, true], 'nothing plays that long')]
    public function it_lets_a_backup_take_over_when_the_best_source_is_silent(string $now, ?float $duration, bool $isNew): void
    {
        $this->report('12:00:00', 'studio', 'A - One', duration: $duration);

        self::assertSame($isNew, $this->report($now, 'stream', 'C - Two')->isNew);
        self::assertFalse($this->report($now, 'stream', 'C - Two', startedAt: $now)->isNew);
        self::assertCount($isNew ? 2 : 1, $this->list());
    }

    #[Test]
    public function it_waits_less_when_the_item_was_named_again(): void
    {
        $this->report('12:00:00', 'studio', 'A - One');
        $this->report('12:03:00', 'studio', 'A - One');

        self::assertFalse($this->report('12:04:59', 'stream', 'C - Two')->isNew);
        self::assertTrue($this->report('12:05:01', 'stream', 'C - Two')->isNew);
    }

    #[Test]
    public function it_goes_back_to_the_best_source_when_that_returns(): void
    {
        $this->report('12:00:00', 'stream', 'A - One');
        $this->report('12:04:00', 'stream', 'C - Two (Live)', album: 'Wrong');
        $play = $this->report('12:04:20', 'studio', 'C - Two', startedAt: '12:04:05', duration: 200.0)->play;

        self::assertSame(['studio', 'C', 'Two', null, false], [$play->source, $play->artist, $play->title, $play->album, $play->startIsEstimated]);
        self::assertSame(['12:04:05 studio C - Two', '12:00:00 stream A - One'], $this->list());
        self::assertSame('12:04:05', $this->history->recent('wxyz')[1]->endedAt?->format('H:i:s'));
        self::assertFalse($this->report('12:04:40', 'stream', 'C - Two (Live)')->isNew);
    }

    #[Test]
    public function it_takes_over_the_details_of_the_best_source(): void
    {
        $this->report('12:00:00', 'stream', 'SANTANA - SMOOTH', album: 'Hits', duration: 100.0, payload: 'stream');
        $play = $this->report('12:00:10', 'studio', 'Santana - Smooth', startedAt: '12:00:02', duration: 294.0, payload: 'studio', sourcePlayId: '7')->play;

        self::assertSame(['studio', 'Santana', 'Smooth', 'Santana - Smooth'], [$play->source, $play->artist, $play->title, $play->originalTitle]);
        self::assertSame(['Hits', 294.0, 'studio', '7'], [$play->album, $play->duration, $play->payload, $play->sourcePlayId]);
        self::assertSame(['12:00:02 studio Santana - Smooth'], $this->list());
    }

    #[Test]
    public function it_replaces_what_a_backup_saved_when_the_history_comes_in(): void
    {
        $this->report('12:00:00', 'stream', 'A - One (Live)');
        $this->report('12:04:00', 'stream', 'C - Two (Live)');
        $this->report('12:08:00', 'stream', 'D - Three (Live)');

        foreach (['12:08:03' => 'D - Three', '12:04:02' => 'C - Two', '11:59:58' => 'A - One'] as $time => $title) {
            self::assertFalse($this->report('12:09:00', 'studio', $title, startedAt: $time, isPast: true)->isNew);
        }

        self::assertSame(['12:08:03 studio D - Three', '12:04:02 studio C - Two', '11:59:58 studio A - One'], $this->list());
        self::assertSame(['12:08:03', '12:04:02'], array_map(
            static fn(Play $play): ?string => $play->endedAt?->format('H:i:s'),
            array_slice($this->history->recent('wxyz'), 1),
        ));
    }

    #[Test]
    #[TestWith(['12:01:00', false], 'close enough')]
    #[TestWith(['12:01:01', true], 'too far away')]
    public function it_only_replaces_what_started_at_about_the_same_time(string $startedAt, bool $isNew): void
    {
        $this->report('12:00:00', 'stream', 'Slogan', startedAt: '12:00:00');

        self::assertSame($isNew, $this->report('12:05:00', 'studio', 'A - One', startedAt: $startedAt, isPast: true)->isNew);
    }

    #[Test]
    public function it_ignores_old_items_of_a_backup_too(): void
    {
        $this->report('12:00:00', 'studio', 'A - One', startedAt: '12:00:00', duration: 240.0);
        $this->report('12:04:00', 'studio', 'C - Two', startedAt: '12:04:00', duration: 240.0);

        foreach (['11:59:30', '12:00:10', '12:02:00', '12:03:50'] as $time) {
            self::assertFalse($this->report('12:05:00', 'stream', 'Slogan', startedAt: $time, isPast: true)->isNew, $time);
        }

        self::assertTrue($this->report('12:05:00', 'stream', 'Before', startedAt: '11:50:00', isPast: true)->isNew);
    }

    #[Test]
    public function it_keeps_corrections_and_hidden_plays(): void
    {
        $id = $this->report('12:00:00', 'stream', 'A - Wrong')->play->id;
        $this->history->correct($id, title: 'Right');
        $this->history->hide($id);
        $play = $this->report('12:00:10', 'studio', 'B - Other', type: ItemType::Ad, album: 'Album')->play;

        self::assertSame([$id, 'A', 'Right', null], [$play->id, $play->artist, $play->title, $play->album]);
        self::assertNotNull($play->hiddenAt);
        // What the best source sent is still kept.
        self::assertSame(['studio', 'B - Other'], [$play->source, $play->originalTitle]);
    }

    #[Test]
    public function it_only_believes_the_best_source_when_the_station_stops(): void
    {
        $this->report('12:00:00', 'studio', 'A - One', duration: 240.0);
        $receiver = new PlayReceiver($this->history);

        $this->clock->set('12:01:00');
        $receiver->receive(new StationUpdate('wxyz', isOffAir: true, source: 'stream'));
        self::assertNotNull($this->history->nowPlaying('wxyz'));

        $receiver->receive(new StationUpdate('wxyz', isOffAir: true, source: 'studio'));
        self::assertNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    public function it_knows_which_source_says_that_the_station_is_off_air(): void
    {
        $this->report('12:00:00', 'studio', 'A - One', duration: 240.0);
        $this->clock->set('12:01:00');
        new PlayReceiver($this->history)->receive(new AzuraCastReader()->read('wxyz', '{"is_online": false}'));

        self::assertNotNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    public function it_puts_sources_that_are_not_ranked_last(): void
    {
        $this->report('12:00:00', 'stream', 'A - One', duration: 240.0);

        self::assertFalse($this->report('12:01:00', 'other', 'C - Two')->isNew);
        self::assertTrue($this->report('12:07:00', 'other', 'C - Two')->isNew);
        self::assertTrue($this->report('12:08:00', 'another', 'D - Three')->isNew);
    }

    #[Test]
    public function it_treats_all_sources_the_same_without_a_ranking(): void
    {
        $this->history = $this->historyWith(new HistoryConfig(sourceRanking: ['studio', 'stream'], stationSourceRankings: ['wxyz' => []]));
        $this->report('12:00:00', 'studio', 'A - One', duration: 240.0);

        self::assertTrue($this->report('12:01:00', 'stream', 'C - Two')->isNew);
    }

    /**
     * @param list<string> $ranking
     */
    #[Test]
    #[TestWith([['studio', 'studio'], 120.0])]
    #[TestWith([['studio'], -1.0])]
    #[TestWith([['studio'], NAN])]
    public function it_refuses_settings_that_make_no_sense(array $ranking, float $backupAfter): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HistoryConfig(sourceRanking: $ranking, backupAfter: $backupAfter);
    }

    private function historyWith(HistoryConfig $config): PlaylistHistory
    {
        return new PlaylistHistory(new MemoryPlayStorage(), $config, $this->clock);
    }

    private function report(
        string $now,
        string $source,
        string $title,
        ItemType $type = ItemType::Unknown,
        ?string $startedAt = null,
        ?float $duration = null,
        ?string $album = null,
        ?string $payload = null,
        ?string $sourcePlayId = null,
        bool $isPast = false,
    ): RecordedPlay {
        $this->clock->set($now);

        return $this->history->record(new PlayReport(
            station: 'wxyz',
            source: $source,
            title: $title,
            type: $type,
            startedAt: $startedAt === null ? null : new DateTimeImmutable("2026-12-27 {$startedAt} UTC"),
            duration: $duration,
            album: $album,
            sourcePlayId: $sourcePlayId,
            payload: $payload,
            isPast: $isPast,
        ));
    }

    /**
     * @return list<string> Newest first.
     */
    private function list(): array
    {
        return array_map(
            static fn(Play $play): string => "{$play->startedAt->format('H:i:s')} {$play->source} {$play->artist} - {$play->title}",
            $this->history->search(new PlayQuery('wxyz', types: ItemType::cases()))->plays,
        );
    }
}
