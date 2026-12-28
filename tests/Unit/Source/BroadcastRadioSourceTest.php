<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\BroadcastRadioSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BroadcastRadioSourceTest extends TestCase
{
    private const string PLAYING = '{"stationId": 8, "title": "Smooth", "artist": "Santana", "artworkUrl": null, "mediaItemId": "5303", "mediaItemType": 7, "startDate": "2026-12-28T12:00:00.000Z"}';

    private const string SLOGAN = '{"stationId": 8, "title": "Non Stop Tunes", "artist": "", "startDate": "2026-12-28T12:00:00.000Z", "default": true}';

    private const string PAST = '[{"title": "Thank You", "artist": "Dido", "startDate": "2026-12-28T11:55:45.000Z"}, {"title": "No time", "artist": "A"}, {"title": "", "startDate": "2026-12-28T11:50:00.000Z"}]';

    #[Test]
    public function it_asks_what_is_and_was_playing(): void
    {
        $client = new FakeHttpClient($this->message(self::PLAYING));
        $update = new BroadcastRadioSource(8, new MessageFetcher($client))->latest('wxyz');
        $current = $update->current;

        self::assertSame(['https://api.broadcast.radio/api/nowplaying/8'], $client->urls());
        self::assertSame(['wxyz', 'broadcast-radio', 'Santana', 'Smooth'], [$current?->station, $current?->source, $current?->artist, $current?->title]);
        self::assertSame(['2026-12-28 12:00:00', false], [$current?->startedAt?->format('Y-m-d H:i:s'), $current?->isPast]);
        self::assertSame('{"title":"Smooth","artist":"Santana","artworkUrl":null,"mediaItemId":"5303","mediaItemType":"7","startDate":"2026-12-28T12:00:00.000Z"}', $current?->payload);
        self::assertSame(['11:55:45 Dido - Thank You'], array_map(static fn(PlayReport $past): string => "{$past->startedAt?->format('H:i:s')} {$past->artist} - {$past->title}", $update->past));
        self::assertSame([true, null], [$update->past[0]->isPast, $update->past[0]->payload]);
    }

    #[Test]
    public function it_does_not_take_the_slogan_for_a_song(): void
    {
        $update = new BroadcastRadioSource(8, new MessageFetcher(new FakeHttpClient($this->message(self::SLOGAN))))->latest('wxyz');

        self::assertSame([true, 'broadcast-radio', null], [$update->isOffAir, $update->source, $update->current]);
        self::assertCount(1, $update->past);
    }

    #[Test]
    public function it_may_not_say_what_is_playing(): void
    {
        $update = new BroadcastRadioSource(8, new MessageFetcher(new FakeHttpClient($this->message('null'))))->latest('wxyz');

        self::assertSame([false, null], [$update->isOffAir, $update->current]);
    }

    #[Test]
    #[TestWith(['{"success": false, "error": "Station not found"}'])]
    #[TestWith(['[]'])]
    #[TestWith(['<html>'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new BroadcastRadioSource(8, new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    #[Test]
    #[TestWith([0])]
    #[TestWith([-1])]
    public function it_refuses_a_wrong_id(int $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BroadcastRadioSource($id);
    }

    private function message(string $playing): string
    {
        return '{"success": true, "body": {"now_playing": ' . $playing . ', "schedule": [], "recently_played": ' . self::PAST . '}}';
    }
}
