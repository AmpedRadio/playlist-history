<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Source\CloudRadioSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CloudRadioSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $message = $this->message('Smooth - Santana', '2026-12-28T12:00:00.650Z', 'Santana - Smooth');
        $client = new FakeHttpClient($message);
        $current = new CloudRadioSource('f6844eec', new MessageFetcher($client))->latest('wxyz')->current;

        self::assertSame(['https://public.cloudrad.io/f6844eec/status'], $client->urls());
        self::assertSame(['wxyz', 'cloudradio', 'Santana', 'Smooth'], [$current?->station, $current?->source, $current?->artist, $current?->title]);
        self::assertSame(['12:00:00.650', $message], [$current?->startedAt?->format('H:i:s.v'), $current?->payload]);
    }

    #[Test]
    #[TestWith(['Smooth - Live - Santana', 'Santana - Smooth - Live', 'Santana', 'Smooth - Live'])]
    #[TestWith(['Smooth - Santana - Friends', 'Santana - Friends - Smooth', 'Santana - Friends', 'Smooth'])]
    #[TestWith(['Santana - Smooth', 'Santana - Smooth', 'Santana', 'Smooth'], 'the order is the same')]
    #[TestWith(['Smooth - Live - Santana', 'Dido - Thank You', 'Santana', 'Smooth - Live'], 'the history is behind')]
    #[TestWith(['Smooth - Santana', null, 'Santana', 'Smooth'], 'there is no history')]
    #[TestWith(['Station news', null, null, 'Station news'])]
    public function it_finds_out_which_part_is_the_artist(string $title, ?string $newest, ?string $artist, string $expected): void
    {
        $source = new CloudRadioSource('f6844eec', new MessageFetcher(new FakeHttpClient($this->message($title, null, $newest))));
        $current = $source->latest('wxyz')->current;

        self::assertSame([$artist, $expected, null], [$current?->artist, $current?->title, $current?->startedAt]);
    }

    #[Test]
    public function it_knows_when_a_station_is_off_air(): void
    {
        $update = new CloudRadioSource('f6844eec', new MessageFetcher(new FakeHttpClient('{"status": "offline", "current_track": {"title": "Old - One"}}')))->latest('wxyz');

        self::assertSame([true, 'cloudradio', null], [$update->isOffAir, $update->source, $update->current]);
    }

    #[Test]
    #[TestWith(['{"status": "online"}'])]
    #[TestWith(['{"status": "online", "current_track": {"title": " - "}}'])]
    public function it_may_not_say_what_is_playing(string $message): void
    {
        $update = new CloudRadioSource('f6844eec', new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');

        self::assertSame([false, null], [$update->isOffAir, $update->current]);
    }

    #[Test]
    #[TestWith(['{"error": "Stream not found"}'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new CloudRadioSource('f6844eec', new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['../x'])]
    #[TestWith(["f6844eec\n"])]
    public function it_refuses_a_wrong_id(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CloudRadioSource($id);
    }

    private function message(string $title, ?string $time, ?string $newest): string
    {
        return json_encode([
            'status' => 'online',
            'current_track' => ['title' => $title, 'start_time' => $time],
            'history' => $newest === null ? [] : [['title' => $newest], ['title' => 'Moby - Porcelain']],
        ], JSON_THROW_ON_ERROR);
    }
}
