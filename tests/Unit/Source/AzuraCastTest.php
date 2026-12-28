<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\AzuraCastSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AzuraCastTest extends TestCase
{
    #[Test]
    public function it_reads_the_current_item(): void
    {
        $message = $this->message();
        $update = new AzuraCastReader()->read('my-station', $message);
        $current = $update->current;

        self::assertNotNull($current);
        self::assertSame(['my-station', 'azuracast'], [$current->station, $current->source]);
        self::assertSame(['Santana', 'Smooth', 'Supernatural'], [$current->artist, $current->title, $current->album]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        self::assertSame([287.0, 'USAR19900033', 'Gold'], [$current->duration, $current->isrc, $current->category]);
        self::assertSame(['513666', 'bd9c4e8555b46915f48160323702d0af'], [$current->sourcePlayId, $current->sourceTrackId]);
        self::assertSame([$message, false], [$current->payload, $current->isPast]);
        self::assertFalse($update->isOffAir);
    }

    #[Test]
    public function it_reads_what_was_played_before(): void
    {
        [$jingle, $song] = new AzuraCastReader()->read('wxyz', $this->message())->past;

        self::assertSame([null, 'WXYZ Sweeper 4', 'Jingles'], [$jingle->artist, $jingle->title, $jingle->category]);
        self::assertSame(['Dido', 'Thank You', '513664'], [$song->artist, $song->title, $song->sourcePlayId]);
        self::assertSame([true, null], [$song->isPast, $song->payload]);
    }

    #[Test]
    public function it_knows_when_a_station_is_off_air(): void
    {
        $update = new AzuraCastReader()->read('wxyz', '{"is_online": false, "now_playing": {"song": {"title": "Old"}}, "song_history": []}');

        self::assertTrue($update->isOffAir);
        self::assertNull($update->current);
    }

    #[Test]
    public function it_leaves_out_what_it_cannot_use(): void
    {
        $update = new AzuraCastReader()->read('wxyz', json_encode([
            'is_online' => true,
            'now_playing' => ['sh_id' => 0, 'played_at' => 0, 'duration' => 'long', 'song' => ['id' => 'x', 'text' => 'Dido - Thank You', 'title' => "\u{A0}"]],
            'song_history' => [
                'text',
                null,
                ['played_at' => 1798372545, 'song' => ['title' => '']],
                ['played_at' => 1798372545, 'song' => ['title' => null, 'text' => ' - ']],
                ['played_at' => null, 'song' => ['title' => 'No time']],
                ['played_at' => 1798372545, 'song' => ['title' => ['a list']]],
            ],
        ], JSON_THROW_ON_ERROR));

        $current = $update->current;

        self::assertNotNull($current);
        self::assertSame(['Dido', 'Thank You', null], [$current->artist, $current->title, $current->startedAt]);
        self::assertSame([null, null, null], [$current->duration, $current->sourcePlayId, $current->sourceTrackId]);
        self::assertSame([], $update->past);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['<html></html>'])]
    #[TestWith(['"text"'])]
    #[TestWith(['[]'])]
    #[TestWith(['{"now_playing": {}}'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new AzuraCastReader()->read('wxyz', $message);
    }

    #[Test]
    #[TestWith(['https://radio.example.com', 'wxyz', 'https://radio.example.com/api/nowplaying/wxyz'])]
    #[TestWith(['http://10.0.0.5:8080/', '../admin?x', 'http://10.0.0.5:8080/api/nowplaying/..%2Fadmin%3Fx'])]
    public function it_asks_the_server(string $server, string $stationName, string $expected): void
    {
        $client = new FakeHttpClient($this->message());
        $update = new AzuraCastSource($server, $stationName, new MessageFetcher($client))->latest('mine');

        self::assertSame([$expected], $client->urls());
        self::assertSame(['mine', 'Smooth'], [$update->current?->station, $update->current?->title]);
    }

    #[Test]
    #[TestWith(['', 'wxyz'])]
    #[TestWith(['radio.example.com', 'wxyz'])]
    #[TestWith(['file:///etc', 'wxyz'])]
    #[TestWith(['https://name:password@radio.example.com', 'wxyz'])]
    #[TestWith(['https://radio.example.com?x=', 'wxyz'])]
    #[TestWith(['https://radio.example.com', ' '])]
    public function it_refuses_a_wrong_address(string $server, string $stationName): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AzuraCastSource($server, $stationName);
    }

    private function message(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/azuracast-nowplaying.json');
    }
}
