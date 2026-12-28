<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Testing;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Checks that a storage does what PlaylistHistory needs. Extend it in your own tests, which need PHPUnit:
 *
 *     final class MyPlayStorageTest extends PlayStorageTestCase
 *     {
 *         protected function createStorage(): PlayStorageInterface
 *         {
 *             return new MyPlayStorage();
 *         }
 *     }
 *
 * It cannot check that `lock()` keeps other processes out, so test that yourself.
 */
abstract class PlayStorageTestCase extends TestCase
{
    protected PlayStorageInterface $storage;

    #[Override]
    protected function setUp(): void
    {
        $this->storage = $this->createStorage();
    }

    #[Test]
    public function it_returns_exactly_what_was_saved(): void
    {
        $full = new Play(
            id: 'full',
            station: 'wxyz',
            source: 'zetta',
            artist: 'Björk',
            title: "It's Oh So Quiet 🎵",
            originalArtist: 'BJÖRK',
            originalTitle: "IT'S OH SO QUIET 🎵",
            startedAt: $this->time('12:00:00.123'),
            lastSeenAt: $this->time('12:01:00.100'),
            type: ItemType::Song,
            reportedType: ItemType::Ad,
            startIsEstimated: true,
            endedAt: $this->time('12:03:38'),
            endIsEstimated: true,
            duration: 218.456,
            album: 'Post',
            label: 'One Little Independent',
            isrc: 'GBAKW9500013',
            category: 'MUS',
            sourcePlayId: 'play-1',
            sourceTrackId: 'track-1',
            songId: 'song-1',
            correctedAt: $this->time('13:00:00'),
            hiddenAt: $this->time('14:00:00'),
            payload: "<song>\n  <title>It's Oh So Quiet 🎵</title>\n</song>",
        );
        $this->storage->save($full);
        $this->storage->save($this->play('plain', '12:00:00'));

        self::assertEquals($full, $this->storage->find('full'));
        self::assertEquals($this->play('plain', '12:00:00'), $this->storage->find('plain'));
        self::assertNull($this->storage->find('missing'));
    }

    #[Test]
    public function it_replaces_a_play_with_the_same_id(): void
    {
        $this->storage->save($this->play('a', '12:00:00'));
        $changed = $this->play('a', '12:00:00')->endingAt($this->time('12:03:00'), isEstimated: true);
        $this->storage->save($changed);

        self::assertEquals($changed, $this->storage->find('a'));
        self::assertCount(1, $this->storage->search(new PlayQuery('wxyz'))->plays);
    }

    #[Test]
    public function it_finds_the_plays_around_a_time(): void
    {
        self::assertNull($this->storage->latest('wxyz'));

        // Saved out of order on purpose. "b2" started at the same moment as "b1".
        foreach (['c' => '12:08:00', 'a' => '12:00:00', 'b2' => '12:04:00.500', 'b1' => '12:04:00.500'] as $id => $time) {
            $this->storage->save($this->play($id, $time));
        }

        $this->storage->save($this->play('other', '12:09:00', station: 'WXYZ'));

        self::assertSame('c', $this->storage->latest('wxyz')?->id);
        self::assertSame('b2', $this->storage->latest('wxyz', $this->time('12:04:00.500'))?->id);
        self::assertSame('a', $this->storage->latest('wxyz', $this->time('12:04:00.499'))?->id);
        self::assertNull($this->storage->latest('wxyz', $this->time('11:59:59')));
        self::assertSame('b1', $this->storage->next('wxyz', $this->time('12:00:00'))?->id);
        self::assertSame('c', $this->storage->next('wxyz', $this->time('12:04:00.500'))?->id);
        self::assertNull($this->storage->next('wxyz', $this->time('12:08:00')));
    }

    #[Test]
    public function it_finds_the_plays_between_two_times(): void
    {
        foreach (['d' => '12:03:00.001', 'c' => '12:03:00', 'b' => '12:01:00', 'a' => '12:00:59.999'] as $id => $time) {
            $this->storage->save($this->play($id, $time)->withHiddenAt($this->time('13:00:00')));
        }

        $this->storage->save($this->play('other', '12:02:00', station: 'WXYZ'));

        self::assertSame(['b', 'c'], array_column($this->storage->between('wxyz', $this->time('12:01:00'), $this->time('12:03:00')), 'id'));
        self::assertSame([], $this->storage->between('wxyz', $this->time('12:04:00'), $this->time('12:05:00')));
    }

    #[Test]
    public function it_finds_nothing_for_an_id_that_can_not_be_one(): void
    {
        self::assertNull($this->storage->find("a\xFF"));
        self::assertNull($this->storage->find("a\0"));
    }

    #[Test]
    public function it_finds_a_play_by_the_id_from_its_source(): void
    {
        $this->storage->save($this->play('old', '12:00:00', sourcePlayId: '7'));
        $this->storage->save($this->play('new', '13:00:00', sourcePlayId: '7'));

        self::assertSame('new', $this->storage->findBySource('wxyz', 'test', '7')?->id);
        self::assertNull($this->storage->findBySource('wxyz', 'other', '7'));
        self::assertNull($this->storage->findBySource('other', 'test', '7'));
    }

    #[Test]
    public function it_searches_by_type_time_and_text(): void
    {
        $this->storage->save($this->play('song', '12:00:00', type: ItemType::Song, artist: 'Beyoncé', title: 'Crazy in Love'));
        $this->storage->save($this->play('unknown', '12:04:00', artist: 'AC/DC', title: '100% Rock_Off!'));
        $this->storage->save($this->play('ad', '12:08:00', type: ItemType::Ad, title: 'Buy a car'));
        $this->storage->save($this->play('hidden', '12:09:00')->withHiddenAt($this->time('13:00:00')));

        self::assertSame(['unknown', 'song'], $this->found(new PlayQuery('wxyz')));
        self::assertSame(['ad'], $this->found(new PlayQuery('wxyz', types: [ItemType::Ad])));
        self::assertSame([], $this->found(new PlayQuery('wxyz', types: [])));
        self::assertSame(['hidden', 'unknown', 'song'], $this->found(new PlayQuery('wxyz', includeHidden: true)));
        self::assertSame(['unknown'], $this->found(new PlayQuery('wxyz', from: $this->time('12:04:00'))));
        self::assertSame(['song'], $this->found(new PlayQuery('wxyz', until: $this->time('12:04:00'))));
        self::assertSame(['song'], $this->found(new PlayQuery('wxyz', text: 'LOVE beyonce')));
        self::assertSame(['unknown'], $this->found(new PlayQuery('wxyz', text: '100% rock')));
        self::assertSame([], $this->found(new PlayQuery('wxyz', text: 'beyonce rock')));
        self::assertSame([], $this->found(new PlayQuery('wxyz', text: '%')));
        self::assertSame([], $this->found(new PlayQuery('wxyz', text: "' OR 1=1 --")));
    }

    #[Test]
    public function it_also_finds_a_text_by_the_song(): void
    {
        $this->storage->save($this->play('names', '12:00:00', artist: 'Santana', title: 'Smooth'));
        $this->storage->save($this->play('song', '12:01:00', artist: 'Santanna', title: 'Smoth')->withSong('1'));
        $this->storage->save($this->play('corrected', '12:02:00', artist: 'Santanna', title: 'Smoth')->withCorrection($this->time('13:00:00'), null, 'Smoooth', null, null, null)->withSong('1'));
        $this->storage->save($this->play('hidden', '12:03:00', artist: 'Santanna', title: 'Smoth')->withSong('1')->withHiddenAt($this->time('13:00:00')));
        $this->storage->save($this->play('another', '12:04:00', artist: 'Prince', title: 'Kiss')->withSong('3'));

        self::assertSame(['names'], $this->found(new PlayQuery('wxyz', text: 'santana smooth')));
        self::assertSame(['song', 'names'], $this->found(new PlayQuery('wxyz', text: 'santana smooth')->withSongIds(['2', '1'])));
        self::assertSame(['song'], $this->found(new PlayQuery('wxyz', from: $this->time('12:00:30'), text: 'santana smooth')->withSongIds(['1'])));
        self::assertSame([], $this->found(new PlayQuery('other', text: 'santana smooth')->withSongIds(['1'])));
        self::assertCount(4, $this->found(new PlayQuery('wxyz')->withSongIds(['1'])));
    }

    #[Test]
    public function it_leaves_out_what_was_over_too_soon(): void
    {
        $this->storage->save($this->play('short', '12:00:00')->endingAt($this->time('12:00:09.999'), isEstimated: true));
        $this->storage->save($this->play('long', '12:01:00')->endingAt($this->time('12:01:10'), isEstimated: true));
        $this->storage->save($this->play('jingle', '12:02:00', type: ItemType::Jingle)->endingAt($this->time('12:02:05'), isEstimated: true));
        $this->storage->save($this->play('midnight', '23:59:55')->endingAt($this->time('23:59:55')->modify('+20 seconds'), isEstimated: true));
        $this->storage->save($this->play('playing', '23:59:59'));

        self::assertSame(['playing', 'midnight', 'long'], $this->found(new PlayQuery('wxyz', minimumPlayTime: 10.0)));
        self::assertSame(['playing', 'midnight', 'jingle', 'long'], $this->found(new PlayQuery('wxyz', types: ItemType::cases(), minimumPlayTime: 10.0)));
        self::assertSame(['playing', 'midnight', 'long', 'short'], $this->found(new PlayQuery('wxyz', minimumPlayTime: 0.0)));
        self::assertSame(['playing', 'midnight', 'long', 'short'], $this->found(new PlayQuery('wxyz')));
    }

    #[Test]
    public function it_returns_one_page_at_a_time(): void
    {
        foreach (['a' => '12:00:00', 'b' => '12:04:00', 'c' => '12:04:00', 'd' => '12:08:00'] as $id => $time) {
            $this->storage->save($this->play($id, $time));
        }

        $first = $this->storage->search(new PlayQuery('wxyz', limit: 2));
        $second = $this->storage->search(new PlayQuery('wxyz', limit: 2, olderThan: $first->next));

        self::assertSame(['d', 'c'], array_column($first->plays, 'id'));
        self::assertSame(['b', 'a'], array_column($second->plays, 'id'));
        self::assertSame(['c', null], [$first->next, $second->next]);
    }

    #[Test]
    public function it_refuses_a_page_of_another_station(): void
    {
        $this->storage->save($this->play('a', '12:00:00', station: 'other'));
        $this->expectException(InvalidArgumentException::class);

        $this->storage->search(new PlayQuery('wxyz', olderThan: 'a'));
    }

    #[Test]
    public function it_keeps_all_of_the_work_or_none_of_it(): void
    {
        $result = $this->storage->lock('wxyz', function (): ?Play {
            $this->storage->save($this->play('kept', '12:00:00'));

            return $this->storage->find('kept');
        });

        try {
            $this->storage->lock('wxyz', function (): never {
                $this->storage->save($this->play('undone', '12:04:00'));

                throw new RuntimeException('Something went wrong.');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('Something went wrong.', $exception->getMessage());
        }

        self::assertSame('kept', $result?->id);
        self::assertNotNull($this->storage->find('kept'));
        self::assertNull($this->storage->find('undone'));
    }

    #[Test]
    public function it_counts_categories(): void
    {
        $this->storage->save($this->play('old', '11:00:00', category: 'OLD'));
        $this->storage->save($this->play('a', '12:00:00', category: 'COM'));
        $this->storage->save($this->play('b', '12:01:00', category: 'MUS'));
        $this->storage->save($this->play('c', '12:02:00', category: 'MUS')->withHiddenAt($this->time('13:00:00')));
        $this->storage->save($this->play('d', '12:03:00', category: '42'));
        $this->storage->save($this->play('none', '12:04:00'));
        $this->storage->save($this->play('other', '12:05:00', station: 'other', category: 'COM'));

        self::assertSame(['MUS' => 2, '42' => 1, 'COM' => 1], $this->storage->countCategories('wxyz', $this->time('12:00:00')));
        self::assertSame(['MUS' => 2, '42' => 1, 'COM' => 1, 'OLD' => 1], $this->storage->countCategories('wxyz'));
    }

    #[Test]
    public function it_forgets_old_original_messages(): void
    {
        $this->storage->save($this->play('old', '12:00:00', payload: 'message'));
        $this->storage->save($this->play('empty', '12:01:00'));
        $this->storage->save($this->play('new', '12:04:00', payload: 'message'));

        self::assertSame(1, $this->storage->forgetPayloads($this->time('12:04:00')));
        self::assertNull($this->storage->find('old')?->payload);
        self::assertSame('message', $this->storage->find('new')?->payload);
    }

    /**
     * An empty storage.
     */
    abstract protected function createStorage(): PlayStorageInterface;

    private function time(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-27 {$time} UTC");
    }

    /**
     * @return list<string>
     */
    private function found(PlayQuery $query): array
    {
        return array_column($this->storage->search($query)->plays, 'id');
    }

    private function play(
        string $id,
        string $time,
        string $station = 'wxyz',
        ItemType $type = ItemType::Unknown,
        ?string $artist = null,
        string $title = 'Song',
        ?string $sourcePlayId = null,
        ?string $payload = null,
        ?string $category = null,
    ): Play {
        return new Play(
            id: $id,
            station: $station,
            source: 'test',
            artist: $artist,
            title: $title,
            originalArtist: $artist ?? '',
            originalTitle: $title,
            startedAt: $this->time($time),
            lastSeenAt: $this->time($time),
            type: $type,
            category: $category,
            sourcePlayId: $sourcePlayId,
            payload: $payload,
        );
    }
}
