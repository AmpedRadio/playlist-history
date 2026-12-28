<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayDetails;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use AmpedRadio\PlaylistHistory\Tests\FakeFinder;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\MemorySongStorage;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use DateTimeImmutable;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * How the history works together with a song library.
 */
final class PlaylistHistorySongsTest extends TestCase
{
    private FakeClock $clock;

    private FakeFinder $finder;

    private MemoryPlayStorage $storage;

    private SongLibrary $library;

    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:00');
        $this->finder = new FakeFinder();
        $this->storage = new MemoryPlayStorage();
        $this->library = new SongLibrary(new MemorySongStorage(), $this->finder, clock: $this->clock);
        $this->history = new PlaylistHistory($this->storage, clock: $this->clock, songs: $this->library);
    }

    #[Test]
    public function it_fills_in_a_song_once_it_is_found_and_only_looks_it_up_once(): void
    {
        $first = $this->play('12:00:00', 'Santana - Smooth');
        $other = $this->play('12:00:00', 'santana - smooth', station: 'other');

        self::assertNotNull($first->songId);
        self::assertSame($first->songId, $other->songId);
        self::assertSame(0, $this->finder->lookups);
        self::assertSame(['Santana', 'Smooth', null, []], $this->shown($first));

        $this->library->lookUpDue();
        $again = $this->play('13:00:00', 'Santana - Smooth');

        self::assertNotSame($first->id, $again->id);
        self::assertSame(['SANTANA', 'SMOOTH', 'Found Album', ['https://example.com/1.jpg']], $this->shown($again));
        self::assertSame($this->shown($again), $this->shown($first));
        self::assertSame([], $this->library->lookUpDue());
        self::assertSame(1, $this->finder->lookups);
        self::assertSame($first->songId, $this->storage->find($first->id)?->songId);
    }

    #[Test]
    #[TestWith(['Santana - Smooth', ItemType::Ad])]
    #[TestWith(['The best hits', ItemType::Unknown])]
    public function it_only_links_what_can_be_a_song(string $title, ItemType $type): void
    {
        self::assertNull($this->play('12:00:00', $title, type: $type)->songId);
        self::assertSame([], $this->library->search()->songs);
    }

    #[Test]
    public function it_shows_a_corrected_song_in_the_whole_history(): void
    {
        $play = $this->play('12:00:00', 'Santanna - Smoth');
        $this->library->correct((string) $play->songId, 'Santana', 'Smooth', album: '');

        self::assertSame(['Santana', 'Smooth', null, []], $this->shown($play));
        self::assertSame('Santanna', $this->storage->find($play->id)?->artist);
    }

    #[Test]
    public function it_searches_by_the_names_in_the_library_too(): void
    {
        $wrong = $this->play('12:00:00', 'Santanna - Smoth');
        $right = $this->play('12:10:00', 'Santana - Smooth');
        $this->play('12:20:00', 'Prince - Kiss');
        $byHand = $this->history->correct($this->play('12:30:00', 'Santanna - Smoth')->id, album: 'Live');
        $this->library->correct($wrong->songId ?? '', artist: 'Santana', title: 'Smooth');
        $found = fn(string $text): array => array_column($this->history->search(new PlayQuery('wxyz', text: $text))->plays, 'id');

        self::assertSame([$right->id, $wrong->id], $found('santana smooth'));
        self::assertSame([$byHand->id, $wrong->id], $found('santanna'));
        self::assertSame([], $found('missing'));
        self::assertCount(4, $found(''));
    }

    #[Test]
    public function it_finds_the_plays_of_a_song_that_was_merged(): void
    {
        $duplicate = $this->play('12:00:00', 'Santanna - Smoth');
        $song = $this->play('12:10:00', 'Santana - Smooth');
        $this->library->merge($duplicate->songId ?? '', $song->songId ?? '');

        self::assertSame([$song->id, $duplicate->id], array_column($this->history->search(new PlayQuery('wxyz', text: 'smooth'))->plays, 'id'));
        self::assertSame($duplicate->songId, $this->storage->find($duplicate->id)?->songId);
    }

    #[Test]
    public function it_says_so_when_the_library_cannot_be_searched(): void
    {
        $library = new SongLibrary(new SqlSongStorage(new PDO('sqlite::memory:')), $this->finder, clock: $this->clock);
        $history = new PlaylistHistory($this->storage, clock: $this->clock, songs: $library);

        self::assertSame([], $history->search(new PlayQuery('wxyz'))->plays);
        $this->expectException(StorageException::class);

        $history->search(new PlayQuery('wxyz', text: 'santana'));
    }

    #[Test]
    public function it_prefers_what_was_corrected_in_the_play_itself(): void
    {
        $play = $this->play('12:00:00', 'Santana - Smooth');
        $this->library->lookUpDue();
        $corrected = $this->history->correct($play->id, title: 'Smooth ');
        self::assertSame($play->songId, $corrected->songId);
        self::assertSame(['Santana', 'Smooth', 'Found Album', ['https://example.com/1.jpg']], $this->shown($corrected));

        $corrected = $this->history->correct($play->id, title: 'Maria Maria', album: 'Supernatural');

        self::assertNotNull($corrected->songId);
        self::assertNotSame($play->songId, $corrected->songId);
        self::assertSame(['Santana', 'Maria Maria', 'Supernatural', []], $this->shown($corrected));
        self::assertNull($this->history->correct($play->id, type: ItemType::Ad)->songId);
        // The song itself did not change.
        self::assertSame('SMOOTH', $this->library->find((string) $play->songId)?->title);
    }

    #[Test]
    public function it_prefers_every_detail_that_was_corrected_in_the_play(): void
    {
        $report = new PlayReport('wxyz', 'test', 'Santana - Smooth', isrc: 'USAR19900033');
        $play = $this->history->record($report)->play;
        $this->library->correct((string) $play->songId, album: 'Album', label: 'Label', isrc: 'GBAKW9500013');
        $corrected = $this->history->correct($play->id, album: 'My album', label: 'My label');
        [$details] = $this->history->details([$corrected]);

        self::assertSame(['My album', 'My label', 'USAR19900033'], [$details->album, $details->label, $details->isrc]);
    }

    #[Test]
    public function it_does_not_link_a_song_to_a_play_that_was_corrected_in_the_meantime(): void
    {
        // The library asks for the time while it looks for the song.
        $clock = new class ($this->storage) implements ClockInterface {
            public function __construct(
                private readonly MemoryPlayStorage $storage,
            ) {}

            #[Override]
            public function now(): DateTimeImmutable
            {
                $play = $this->storage->latest('wxyz');
                $time = new DateTimeImmutable('2026-12-27 12:00:00 UTC');

                if ($play !== null) {
                    $this->storage->save($play->withCorrection($time, null, 'Corrected', null, null, null));
                }

                return $time;
            }
        };
        $history = new PlaylistHistory($this->storage, clock: $this->clock, songs: new SongLibrary(new MemorySongStorage(), $this->finder, clock: $clock));
        $play = $history->record(new PlayReport('wxyz', 'test', 'Santana - Smooth'))->play;

        self::assertSame(['Corrected', null], [$play->title, $play->songId]);
    }

    #[Test]
    public function it_links_plays_from_before_there_was_a_library(): void
    {
        $old = new PlaylistHistory($this->storage, clock: $this->clock);
        $play = $old->record(new PlayReport('wxyz', 'test', 'Santana - Smooth'))->play;
        $this->clock->set('12:05:00');
        $old->record(new PlayReport('wxyz', 'test', 'Commercial', type: ItemType::Ad));

        self::assertNull($play->songId);
        self::assertSame(0, $old->linkSongs('wxyz'));
        self::assertSame(1, $this->history->linkSongs('wxyz'));
        self::assertSame(0, $this->history->linkSongs('wxyz'));
        self::assertNotNull($this->storage->find($play->id)?->songId);
    }

    #[Test]
    public function it_links_to_the_right_song_after_a_title_format_was_added(): void
    {
        $wrong = $this->play('12:00:00', 'Deep Disco - Robyn - Honey');
        $config = new HistoryConfig(stationTitleFormats: ['wxyz' => ['Deep Disco - {title}']]);
        new PlaylistHistory($this->storage, $config, $this->clock, $this->library)->applyRules('wxyz');
        $right = $this->storage->find($wrong->id);

        self::assertNotNull($right?->songId);
        self::assertNotSame($wrong->songId, $right->songId);
        self::assertSame('Robyn', $this->library->find($right->songId)?->artist);
    }

    #[Test]
    public function it_gives_details_without_a_library(): void
    {
        $history = new PlaylistHistory($this->storage, clock: $this->clock);
        $plays = [
            $history->record(new PlayReport('wxyz', 'test', 'Santana - Smooth', album: 'Supernatural'))->play,
            $history->record(new PlayReport('other', 'test', 'News'))->play,
        ];

        self::assertSame(['Smooth', 'News'], array_map(static fn(PlayDetails $details): string => $details->title, $history->details($plays)));
        self::assertSame('Supernatural', $history->details($plays)[0]->album);
        self::assertSame([], $history->details([]));
    }

    #[Test]
    public function it_saves_the_play_when_the_library_fails(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $storage = new SqlPlayStorage($pdo);
        $songs = new SqlSongStorage($pdo);
        array_map($pdo->exec(...), $storage->schema());
        $history = new PlaylistHistory($storage, clock: $this->clock, songs: new SongLibrary($songs, $this->finder));

        try {
            $history->record(new PlayReport('wxyz', 'test', 'Santana - Smooth'));
            self::fail('The missing tables went unnoticed.');
        } catch (StorageException $exception) {
            self::assertStringStartsWith('The song library could not do this: ', $exception->getMessage());
        }

        self::assertCount(1, $history->recent('wxyz'));

        array_map($pdo->exec(...), $songs->schema());
        $recorded = $history->record(new PlayReport('wxyz', 'test', 'Santana - Smooth'));

        self::assertFalse($recorded->isNew);
        self::assertNotNull($recorded->play->songId);
    }

    private function play(string $time, string $title, string $station = 'wxyz', ItemType $type = ItemType::Unknown): Play
    {
        $this->clock->set($time);

        return $this->history->record(new PlayReport($station, 'test', $title, type: $type))->play;
    }

    /**
     * @return array{string|null, string, string|null, list<string>}
     */
    private function shown(Play $play): array
    {
        [$details] = $this->history->details([$play]);

        return [$details->artist, $details->title, $details->album, array_column($details->artwork, 'url')];
    }
}
