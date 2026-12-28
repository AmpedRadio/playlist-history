<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\ShoutcastSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShoutcastSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $message = (string) file_get_contents(__DIR__ . '/../../fixtures/shoutcast-stats.json');
        $client = new FakeHttpClient($message);
        $current = new ShoutcastSource('http://stream.example.com:8000', 2, fetcher: new MessageFetcher($client))->latest('wxyz')->current;

        self::assertSame(['http://stream.example.com:8000/stats?sid=2&json=1'], $client->urls());
        self::assertNotNull($current);
        self::assertSame(['wxyz', 'shoutcast', 'Santana', 'Smooth'], [$current->station, $current->source, $current->artist, $current->title]);
        self::assertSame([null, $message, false], [$current->startedAt, $current->payload, $current->isPast]);
    }

    #[Test]
    public function it_asks_what_was_played_before(): void
    {
        $client = new FakeHttpClient((string) file_get_contents(__DIR__ . '/../../fixtures/shoutcast-played.json'));
        $past = $this->source($client)->history('wxyz');

        self::assertSame(['http://stream.example.com:8000/played?sid=1&type=json'], $client->urls());
        self::assertSame(
            ['12:00:00 Smooth 1', '11:55:45 Thank You 1'],
            array_map(static fn(PlayReport $report): string => "{$report->startedAt?->format('H:i:s')} {$report->title} {$report->isPast}", $past),
        );
    }

    #[Test]
    public function it_leaves_out_what_it_cannot_use(): void
    {
        $client = new FakeHttpClient('[{"title": "No time"}, {"playedat": 0, "title": "A"}, {"playedat": "1798372800", "title": ""}, null, "text"]');

        self::assertSame([], $this->source($client)->history('wxyz'));
    }

    #[Test]
    public function it_does_not_ask_for_a_history_that_is_not_public(): void
    {
        $client = new FakeHttpClient();

        self::assertSame([], new ShoutcastSource('http://stream.example.com:8000', hasHistory: false, fetcher: new MessageFetcher($client))->history('wxyz'));
        self::assertSame([], $client->requests);
    }

    #[Test]
    #[TestWith(['{"streamstatus": 0, "songtitle": "Old"}', true])]
    #[TestWith(['{"streamstatus": 1, "songtitle": ""}', false])]
    public function it_may_have_nothing_to_say(string $message, bool $isOffAir): void
    {
        $update = $this->source(new FakeHttpClient($message))->latest('wxyz');

        self::assertSame([$isOffAir, null], [$update->isOffAir, $update->current]);
    }

    #[Test]
    #[TestWith(['{"playedat": 1}'])]
    #[TestWith(['<html></html>'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->source(new FakeHttpClient($message))->history('wxyz');
    }

    #[Test]
    #[TestWith(['stream.example.com', 1])]
    #[TestWith(['http://stream.example.com', 0])]
    public function it_refuses_a_wrong_address(string $server, int $streamId): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ShoutcastSource($server, $streamId);
    }

    private function source(FakeHttpClient $client): ShoutcastSource
    {
        return new ShoutcastSource('http://stream.example.com:8000', fetcher: new MessageFetcher($client));
    }
}
