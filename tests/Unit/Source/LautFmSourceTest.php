<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\LautFmSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LautFmSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_and_was_playing(): void
    {
        $client = new FakeHttpClient(<<<'JSON'
            [
                {"id": 2, "type": "song", "title": "Smooth", "album": "Supernatural", "length": 294, "genre": "Rock", "releaseyear": 1999, "artist": {"name": "Santana", "laut_id": 1},
                    "started_at": "2026-12-28 13:00:00 +0100", "ends_at": "2026-12-28 13:04:50 +0100"},
                {"id": 1, "type": "jingle", "title": "Eins", "length": 5, "artist": {"name": "laut.fm"},
                    "started_at": "2026-12-28 12:59:55 +0100", "ends_at": "2026-12-28 13:00:00 +0100"}
            ]
            JSON);
        $update = new LautFmSource('eins', new MessageFetcher($client))->latest('wxyz');
        $current = $update->current;

        self::assertSame(['https://api.laut.fm/station/eins/last_songs'], $client->urls());
        self::assertSame(['laut.fm', 'Santana', 'Smooth', 'Supernatural', 294.0, 'song', '2'], [
            $current?->source, $current?->artist, $current?->title, $current?->album, $current?->duration, $current?->category, $current?->sourceTrackId,
        ]);
        self::assertSame(['12:00:00', null, false], [$current?->startedAt?->format('H:i:s'), $current?->endedAt, $current?->isPast]);
        self::assertStringEndsWith('"live":null,"artist":"Santana"}', $current->payload ?? '');
        self::assertSame(
            ['11:59:55-12:00:00 Eins jingle'],
            array_map(static fn(PlayReport $past): string => "{$past->startedAt?->format('H:i:s')}-{$past->endedAt?->format('H:i:s')} {$past->title} {$past->category}", $update->past),
        );
    }

    #[Test]
    public function it_does_not_trust_everything_about_a_live_show(): void
    {
        $update = new LautFmSource('eins', new MessageFetcher(new FakeHttpClient(<<<'JSON'
            [
                {"id": 12, "title": "Human", "started_at": "2026-12-28 13:04:02 +0100", "ends_at": "2026-12-28 13:05:02 +0100", "artist": {"name": "The Killers"}, "live": true, "type": "song"},
                {"id": 12, "title": "", "started_at": "2026-12-28 13:04:00 +0100", "ends_at": "2026-12-28 13:04:02 +0100", "artist": {"name": "We Play Everything"}, "live": true, "type": "song"},
                {"id": 12, "title": "Smooth", "started_at": "2026-12-28 13:00:00 +0100", "ends_at": "2026-12-28 13:04:00 +0100", "artist": {"name": "Santana"}, "live": true, "type": "song"}
            ]
            JSON)))->latest('wxyz');

        self::assertSame(['Human', null, null, null], [$update->current?->title, $update->current?->endedAt, $update->current?->category, $update->current?->sourceTrackId]);
        self::assertSame(['Smooth'], array_column($update->past, 'title'));
        self::assertSame('12:04:00', $update->past[0]->endedAt?->format('H:i:s'));
    }

    #[Test]
    public function it_may_not_say_what_is_playing(): void
    {
        $update = new LautFmSource('eins', new MessageFetcher(new FakeHttpClient('[]')))->latest('wxyz');

        self::assertSame([null, []], [$update->current, $update->past]);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['{"id": 1}'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new LautFmSource('eins', new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['../eins'])]
    #[TestWith(["eins\n"])]
    public function it_refuses_a_wrong_id(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LautFmSource($id);
    }
}
