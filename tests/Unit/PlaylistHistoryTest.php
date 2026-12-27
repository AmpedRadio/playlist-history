<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlayNotFoundException;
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

final class PlaylistHistoryTest extends TestCase
{
    private FakeClock $clock;

    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:00');
        $this->history = new PlaylistHistory(new MemoryPlayStorage(), clock: $this->clock);
    }

    #[Test]
    public function it_extends_the_last_play_when_the_same_item_is_reported_again(): void
    {
        $first = $this->report('12:00:00', 'Santana - Smooth');
        $second = $this->report('12:00:30', 'SANTANA – Smooth', album: 'Supernatural', type: ItemType::Song);

        self::assertSame([true, false], [$first->isNew, $second->isNew]);
        self::assertSame($first->play->id, $second->play->id);
        self::assertSame(['12:00:00 Santana - Smooth'], $this->list());
        self::assertSame(['Supernatural', ItemType::Song], [$second->play->album, $second->play->type]);
        self::assertSame('12:00:30', $second->play->lastSeenAt->format('H:i:s'));
    }

    #[Test]
    public function it_ends_a_play_when_the_next_one_starts(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:03:20', 'B - Two');
        [$two, $one] = $this->history->recent('wxyz');

        self::assertSame(['12:03:20', true], [$one->endedAt?->format('H:i:s'), $one->endIsEstimated]);
        self::assertNull($two->endedAt);
        self::assertSame($two->id, $this->history->nowPlaying('wxyz')?->id);
    }

    #[Test]
    #[TestWith(['12:02:00', '12:02:00'], 'cut short')]
    #[TestWith(['12:03:30', '12:03:30'], 'a little late')]
    #[TestWith(['12:30:00', '12:03:00'], 'after a silence')]
    public function it_uses_the_length_when_nothing_followed_for_a_while(string $nextStart, string $expectedEnd): void
    {
        $this->report('12:00:00', 'A - One', duration: 180.0);
        $this->report($nextStart, 'B - Two');

        self::assertSame($expectedEnd, $this->history->recent('wxyz')[1]->endedAt?->format('H:i:s'));
    }

    #[Test]
    public function it_adds_a_song_that_really_is_played_again(): void
    {
        $this->report('12:00:00', 'A - One', sourcePlayId: '1');
        $this->report('12:03:00', 'A - One', sourcePlayId: '2');
        $this->report('12:06:00', 'A - One', sourcePlayId: '2');

        self::assertSame(['12:03:00 A - One', '12:00:00 A - One'], $this->list());
    }

    #[Test]
    #[TestWith(['12:00:20', 1], 'another source that runs behind')]
    #[TestWith(['12:03:00', 2], 'a second play')]
    public function it_compares_reported_start_times(string $secondStart, int $plays): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00');
        $this->report('12:03:05', 'A - One', startedAt: $secondStart);

        self::assertCount($plays, $this->list());
    }

    #[Test]
    public function it_waits_for_a_source_that_runs_behind(): void
    {
        $this->report('12:00:00', 'A - One', source: 'studio');
        $this->report('12:03:00', 'Jingle', source: 'studio', type: ItemType::Jingle);
        $this->report('12:03:08', 'B - Two', source: 'studio');
        self::assertFalse($this->report('12:03:20', 'A - One', source: 'stream')->isNew);
        self::assertFalse($this->report('12:03:35', 'B - Two', source: 'stream')->isNew);

        self::assertSame(['12:03:08 B - Two', '12:00:00 A - One'], $this->list());
        self::assertSame('12:03:00', $this->history->recent('wxyz')[1]->endedAt?->format('H:i:s'));
        self::assertTrue($this->report('12:06:00', 'A - One', source: 'stream')->isNew);
    }

    #[Test]
    public function it_believes_a_source_that_goes_back_to_the_last_song_itself(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:03:00', 'B - Two');

        self::assertTrue($this->report('12:03:20', 'A - One')->isNew);
    }

    #[Test]
    public function it_adds_a_new_play_after_a_long_silence(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:14:00', 'A - One');
        self::assertFalse($this->report('12:28:00', 'A - One')->isNew);
        self::assertTrue($this->report('12:44:00', 'A - One')->isNew);
    }

    #[Test]
    public function it_moves_the_start_back_when_a_source_knows_better(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:04:00', 'B - Two');
        $result = $this->report('12:04:30', 'B - Two', startedAt: '12:03:10');

        self::assertFalse($result->isNew);
        self::assertSame(['12:03:10 B - Two', '12:00:00 A - One'], $this->list());
        self::assertFalse($result->play->startIsEstimated);
        self::assertSame('12:03:10', $this->history->recent('wxyz')[1]->endedAt?->format('H:i:s'));
    }

    #[Test]
    public function it_puts_late_reports_in_their_place(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00');
        $this->report('12:08:00', 'C - Three', startedAt: '12:08:00');
        $late = $this->report('12:09:00', 'B - Two', startedAt: '12:04:00', isPast: true);
        $this->report('12:09:10', 'B - Two', startedAt: '12:04:00', isPast: true);

        self::assertSame(['12:08:00 C - Three', '12:04:00 B - Two', '12:00:00 A - One'], $this->list());
        self::assertSame('12:08:00', $late->play->endedAt?->format('H:i:s'));
        self::assertSame('12:04:00', $this->history->recent('wxyz')[2]->endedAt?->format('H:i:s'));
        self::assertSame('Three', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    public function it_gives_the_same_history_when_a_list_is_read_from_either_end(): void
    {
        $songs = ['12:00:00' => 'A - One', '12:04:00' => 'B - Two', '12:08:00' => 'C - Three'];

        foreach ([$songs, array_reverse($songs)] as $order) {
            $this->setUp();

            foreach ($order as $time => $title) {
                $this->report('15:00:00', $title, startedAt: $time, isPast: true);
            }

            self::assertSame([null, '12:08:00', '12:04:00'], array_map(
                static fn(Play $play): ?string => $play->endedAt?->format('H:i:s'),
                $this->history->recent('wxyz'),
            ));
            self::assertNull($this->history->nowPlaying('wxyz'));
        }
    }

    #[Test]
    public function it_ignores_a_start_in_the_future(): void
    {
        $result = $this->report('12:00:00', 'A - One', startedAt: '17:00:00');

        self::assertSame('12:00:00', $result->play->startedAt->format('H:i:s'));
        self::assertTrue($result->play->startIsEstimated);
    }

    #[Test]
    public function it_keeps_the_order_when_another_clock_is_ahead(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:30');
        $this->report('12:00:10', 'B - Two');

        self::assertSame('Two', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    public function it_uses_an_old_id_again_for_another_song(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00', sourcePlayId: '1');
        $this->clock->set('12:00:00 +3 days');
        $result = $this->history->record(new PlayReport('wxyz', 'test', 'B - Two', sourcePlayId: '1'));

        self::assertTrue($result->isNew);
    }

    #[Test]
    public function it_knows_when_nothing_is_playing(): void
    {
        self::assertNull($this->history->nowPlaying('wxyz'));
        self::assertNull($this->history->stop('wxyz'));

        $this->report('12:00:00', 'A - One', duration: 180.0);
        $this->clock->set('12:10:00');
        self::assertNotNull($this->history->nowPlaying('wxyz'));
        $this->clock->set('12:18:01');
        self::assertNull($this->history->nowPlaying('wxyz'));

        $this->report('12:20:00', 'B - Two');
        $this->clock->set('12:22:00');
        $stopped = $this->history->stop('wxyz');
        self::assertSame(['12:22:00', false], [$stopped?->endedAt?->format('H:i:s'), $stopped?->endIsEstimated]);
        self::assertNull($this->history->nowPlaying('wxyz'));

        $this->report('12:23:00', 'C - Ad', type: ItemType::Ad);
        self::assertNull($this->history->nowPlaying('wxyz'));
        self::assertNotNull($this->history->nowPlaying('wxyz', ItemType::cases()));
    }

    #[Test]
    public function it_saves_ads_but_does_not_list_them(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->report('12:03:00', 'Buy a car', type: ItemType::Ad);

        self::assertSame(['12:00:00 A - One'], $this->list());
        self::assertCount(2, $this->history->search(new PlayQuery('wxyz', types: ItemType::cases()))->plays);
    }

    #[Test]
    public function it_keeps_corrections_when_the_source_reports_again(): void
    {
        $id = $this->report('12:00:00', 'Santanna - Smoth', album: 'Wrong')->play->id;
        $this->history->correct($id, artist: 'Santana', title: ' Smooth ', album: '', type: ItemType::Song);
        $again = $this->report('12:00:30', 'Santanna - Smoth', album: 'Wrong', type: ItemType::Ad);

        self::assertFalse($again->isNew);
        self::assertSame(['Santana', 'Smooth', null, ItemType::Song], [$again->play->artist, $again->play->title, $again->play->album, $again->play->type]);
        self::assertSame('Santanna - Smoth', $again->play->originalTitle);
        self::assertSame('Smooth', $this->history->correct($id, title: '')->title);
    }

    #[Test]
    public function it_hides_a_play_without_adding_it_again(): void
    {
        $id = $this->report('12:00:00', 'A - One')->play->id;
        $this->history->hide($id);
        $this->report('12:00:30', 'A - One');

        self::assertSame([], $this->list());
        self::assertNull($this->history->nowPlaying('wxyz'));

        $this->history->restore($id);
        self::assertSame(['12:00:00 A - One'], $this->list());
    }

    #[Test]
    public function it_keeps_stations_apart(): void
    {
        $this->report('12:00:00', 'A - One');
        $this->history->record(new PlayReport('other', 'test', 'A - One'));

        self::assertCount(1, $this->list());
        self::assertCount(1, $this->history->recent('other'));
    }

    #[Test]
    public function it_removes_old_original_messages(): void
    {
        $this->report('12:00:00', 'A - One', payload: 'message');
        self::assertSame(0, $this->history->cleanUp());
        $this->clock->set('12:00:01 +30 days');
        self::assertSame(1, $this->history->cleanUp());
    }

    #[Test]
    public function it_refuses_to_change_a_play_that_does_not_exist(): void
    {
        $this->expectException(PlayNotFoundException::class);

        $this->history->hide('missing');
    }

    #[Test]
    #[TestWith([0.0, 60.0, 30])]
    #[TestWith([NAN, 60.0, 30])]
    #[TestWith([900.0, -1.0, 30])]
    #[TestWith([900.0, 60.0, -1])]
    public function it_refuses_settings_that_make_no_sense(float $quietAfter, float $startTolerance, int $payloadDays): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HistoryConfig($quietAfter, $startTolerance, $payloadDays);
    }

    private function report(
        string $now,
        string $title,
        ItemType $type = ItemType::Unknown,
        ?string $startedAt = null,
        ?float $duration = null,
        ?string $album = null,
        ?string $sourcePlayId = null,
        ?string $payload = null,
        bool $isPast = false,
        string $source = 'test',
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
            static fn(Play $play): string => "{$play->startedAt->format('H:i:s')} {$play->artist} - {$play->title}",
            $this->history->recent('wxyz'),
        );
    }
}
