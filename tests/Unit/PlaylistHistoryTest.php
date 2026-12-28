<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Config\TypeRules;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlayNotFoundException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\Play\UsedCategory;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlaylistHistoryTest extends TestCase
{
    private FakeClock $clock;

    private MemoryPlayStorage $storage;

    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:00');
        $this->storage = new MemoryPlayStorage();
        $this->history = new PlaylistHistory($this->storage, clock: $this->clock);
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
    public function it_goes_on_with_the_same_item_after_a_stop(): void
    {
        $first = $this->report('12:00:00', 'A - One');
        $this->clock->set('12:01:00');
        $this->history->stop('wxyz');
        self::assertNull($this->history->nowPlaying('wxyz'));

        $second = $this->report('12:01:15', 'A - One');

        self::assertSame($first->play->id, $second->play->id);
        self::assertSame($first->play->id, $this->history->nowPlaying('wxyz')?->id);
        self::assertNull($second->play->endedAt);
    }

    #[Test]
    public function it_does_not_believe_that_an_item_goes_on_long_after_its_length(): void
    {
        $this->report('12:00:00', 'A - One', startedAt: '12:00:00', duration: 200.0, sourcePlayId: '7');
        $this->report('12:10:00', 'A - One', startedAt: '12:00:00', duration: 200.0, sourcePlayId: '7');
        self::assertNotNull($this->history->nowPlaying('wxyz'));

        foreach (['12:18:00', '12:25:00', '12:40:00'] as $now) {
            self::assertFalse($this->report($now, 'A - One', startedAt: '12:00:00', duration: 200.0, sourcePlayId: '7')->isNew);
        }

        self::assertNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    public function it_sorts_by_category_and_length(): void
    {
        self::assertSame(ItemType::Ad, $this->report('12:00:00', 'Buy a car', category: 'Commercial')->play->type);
        self::assertSame(ItemType::Other, $this->report('12:01:00', 'Whoosh', duration: 15.0)->play->type);
        self::assertSame(ItemType::Unknown, $this->report('12:02:00', 'A - One', category: 'GOLD')->play->type);
        // The length came later, from another message about the same item.
        self::assertSame(ItemType::Unknown, $this->report('12:06:00', 'Boing')->play->type);
        self::assertSame(ItemType::Other, $this->report('12:06:05', 'Boing', duration: 5.0)->play->type);
    }

    #[Test]
    public function it_uses_the_rules_of_the_station(): void
    {
        $this->useRules(new HistoryConfig(
            typeRules: new TypeRules(['X' => ItemType::Ad]),
            stationTypeRules: ['wxyz' => new TypeRules(['X' => ItemType::Promo])],
        ));

        self::assertSame(ItemType::Promo, $this->report('12:00:00', 'A - One', category: 'x')->play->type);
        self::assertSame(ItemType::Ad, $this->history->record(new PlayReport('other', 'test', 'A - One', category: 'X'))->play->type);
    }

    #[Test]
    public function it_sorts_the_history_again_when_the_rules_change(): void
    {
        $this->report('12:00:00', 'A - One', category: 'K7');
        $this->report('12:03:00', 'B - Two', category: 'K7');
        $this->report('12:06:00', 'C - Three', category: 'GOLD');
        $corrected = $this->report('12:09:00', 'D - Four', category: 'K7')->play->id;
        $this->history->correct($corrected, type: ItemType::Song);
        $noon = new DateTimeImmutable('2026-12-27 12:00:00 UTC');
        self::assertEquals(
            [new UsedCategory('K7', 3, ItemType::Unknown), new UsedCategory('GOLD', 1, ItemType::Unknown)],
            $this->history->categories('wxyz', $noon),
        );

        $this->useRules(new HistoryConfig(typeRules: new TypeRules(['k7' => ItemType::Ad])));

        self::assertSame(1, $this->history->applyRules('wxyz', new DateTimeImmutable('2026-12-27 12:03:00 UTC')));
        self::assertSame(1, $this->history->applyRules('wxyz'));
        self::assertSame(0, $this->history->applyRules('wxyz'));
        self::assertSame(['12:09:00 D - Four', '12:06:00 C - Three'], $this->list());
        self::assertSame(ItemType::Ad, $this->history->categories('wxyz', $noon)[0]->type);
    }

    #[Test]
    public function it_sorts_the_history_again_by_title(): void
    {
        $this->report('12:00:00', 'JINGLE - Summer 04');
        $this->report('12:00:10', 'A - One');
        $this->useRules(new HistoryConfig(typeRules: new TypeRules(titles: ['JINGLE -*' => ItemType::Jingle])));

        self::assertSame(1, $this->history->applyRules('wxyz'));
        self::assertSame(['12:00:10 A - One'], $this->list());
        self::assertSame(ItemType::Jingle, $this->report('12:03:00', 'JINGLE - Summer 05')->play->type);
    }

    #[Test]
    public function it_forgets_the_song_of_an_item_that_is_not_one(): void
    {
        $play = $this->report('12:00:00', 'A - One', category: 'SPOT')->play;
        $this->storage->save($play->withSong('song-1'));
        $this->useRules(new HistoryConfig(typeRules: new TypeRules(categories: ['SPOT' => ItemType::Ad])));
        $this->history->applyRules('wxyz');

        self::assertSame([ItemType::Ad, null], [$this->storage->find($play->id)?->type, $this->storage->find($play->id)?->songId]);
    }

    #[Test]
    public function it_sorts_more_plays_than_fit_on_one_page(): void
    {
        for ($number = 0; $number < 501; $number++) {
            $this->history->record(new PlayReport('wxyz', 'test', "Item {$number}", startedAt: new DateTimeImmutable("2026-12-20 UTC +{$number} minutes"), category: 'K7', isPast: true));
        }

        $this->useRules(new HistoryConfig(typeRules: new TypeRules(['K7' => ItemType::Ad])));

        self::assertSame(501, $this->history->applyRules('wxyz'));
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
    public function it_does_not_list_songs_that_were_skipped(): void
    {
        $this->history = new PlaylistHistory($this->storage, new HistoryConfig(minimumPlayTime: 20.0), $this->clock);
        $this->report('12:00:00', 'A - One');
        $this->report('12:03:00', 'B - Skipped');
        self::assertSame('Skipped', $this->history->nowPlaying('wxyz')?->title);

        $this->report('12:03:08', 'C - Three');

        self::assertSame(['12:03:08 C - Three', '12:00:00 A - One'], $this->list());
        self::assertCount(3, $this->history->search(new PlayQuery('wxyz', minimumPlayTime: 0.0))->plays);
    }

    #[Test]
    #[TestWith([-1.0])]
    #[TestWith([INF])]
    public function it_refuses_a_play_time_that_makes_no_sense(float $seconds): void
    {
        foreach ([static fn() => new HistoryConfig(minimumPlayTime: $seconds), static fn() => new PlayQuery('wxyz', minimumPlayTime: $seconds)] as $create) {
            try {
                $create();
                self::fail('It was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('minimumPlayTime may not be negative.', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function it_searches_a_day_of_the_station(): void
    {
        $chicago = new DateTimeZone('America/Chicago');
        $this->history = new PlaylistHistory($this->storage, new HistoryConfig(timeZone: new DateTimeZone('Europe/Paris'), stationTimeZones: ['wxyz' => $chicago]), $this->clock);
        $this->report('05:59:59', 'A - Yesterday');
        $this->report('06:00:00', 'A - Today');
        $local = $this->history->localTime('wxyz');
        $day = $local->day('2026-12-27');
        $plays = $this->history->search(new PlayQuery('wxyz', $day->from, $day->until))->plays;

        self::assertSame(['Today'], array_column($plays, 'title'));
        self::assertSame('00:00:00', $local->of($plays[0]->startedAt)->format('H:i:s'));
        self::assertSame('Europe/Paris', $this->history->localTime('other')->timeZone->getName());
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
    public function it_keeps_original_messages_for_as_long_as_you_say(): void
    {
        $this->useRules(new HistoryConfig(payloadDays: 2));
        $this->report('12:00:00', 'A - One', payload: 'message');
        $this->clock->set('12:00:00 +2 days');
        self::assertSame(0, $this->history->cleanUp());
        $this->clock->set('12:00:01 +2 days');
        self::assertSame(1, $this->history->cleanUp());
    }

    #[Test]
    public function it_finds_a_play_by_its_id_even_when_it_is_hidden(): void
    {
        $play = $this->report('12:00:00', 'A - One')->play;
        $this->history->hide($play->id);

        self::assertSame('One', $this->history->find($play->id)?->title);
        self::assertNull($this->history->find('missing'));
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

    #[Test]
    public function it_reads_titles_the_way_a_station_writes_them(): void
    {
        $history = new PlaylistHistory($this->storage, new HistoryConfig(stationTitleFormats: [
            'wxyz' => ['Deep Disco - {title}', '{title} | FM4'],
        ]), $this->clock);
        $names = [];

        foreach ([
            new PlayReport('wxyz', 'test', 'Deep Disco - Nando Fortunato - Nobody'),
            new PlayReport('wxyz', 'test', 'BEX - Bounce | FM4'),
            new PlayReport('wxyz', 'test', 'Santana - Smooth'),
            // Some sources split it at the wrong place themselves.
            new PlayReport('wxyz', 'test', 'Robyn - Honey', artist: 'Deep Disco'),
            new PlayReport('other', 'test', 'Deep Disco - Smooth'),
        ] as $report) {
            $play = $history->record($report)->play;
            $names[] = [$play->artist, $play->title];
            self::assertSame([$report->originalArtist, $report->originalTitle], [$play->originalArtist, $play->originalTitle]);
            self::assertFalse($history->record($report)->isNew);
        }

        self::assertSame([['Nando Fortunato', 'Nobody'], ['BEX', 'Bounce'], ['Santana', 'Smooth'], ['Robyn', 'Honey'], ['Deep Disco', 'Smooth']], $names);
    }

    #[Test]
    public function it_applies_new_title_formats_to_the_history(): void
    {
        $play = $this->report('12:00:00', 'Deep Disco - Robyn - Honey')->play;
        $corrected = $this->report('12:05:00', 'Deep Disco - Santanna - Smooth')->play;
        $this->history->correct($corrected->id, artist: 'Santana', title: 'Smooth!');
        $this->report('12:10:00', 'A - One');
        $history = new PlaylistHistory($this->storage, new HistoryConfig(stationTitleFormats: ['wxyz' => ['Deep Disco - {artist} - {title}']]), $this->clock);

        self::assertSame(1, $history->applyRules('wxyz'));
        self::assertSame(['12:10:00 A - One', '12:05:00 Santana - Smooth!', '12:00:00 Robyn - Honey'], $this->list());
        self::assertSame('Deep Disco - Robyn - Honey', $this->storage->find($play->id)?->originalTitle);
        self::assertSame(0, $history->applyRules('wxyz'));
    }

    private function useRules(HistoryConfig $config): void
    {
        $this->history = new PlaylistHistory($this->storage, $config, $this->clock);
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
        ?string $category = null,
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
            category: $category,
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
