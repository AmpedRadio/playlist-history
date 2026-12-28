<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\AiirSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AiirSourceTest extends TestCase
{
    private const string HISTORY = '[{"title": "Santana - Smooth", "listeners": 9, "timestamp": 1798459200500}, {"title": "Dido - Thank You", "artist": "Dido", "listeners": 8, "timestamp": 1798458945000}, {"title": "No - Time"}]';

    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $client = new FakeHttpClient('[{"title": "Santana - Smooth", "listeners": 9, "timestamp": 1798459200500}]');
        $current = $this->source($client)->latest('wxyz')->current;

        self::assertSame(['https://streaming-api.aiir.com/mounts/metadata/history/abcdefghijkvv?limit=1'], $client->urls());
        self::assertSame(['wxyz', 'aiir', 'Santana', 'Smooth', false], [$current?->station, $current?->source, $current?->artist, $current?->title, $current?->isPast]);
        self::assertSame('2026-12-28 12:00:00.500', $current?->startedAt?->format('Y-m-d H:i:s.v'));
        self::assertSame('{"title":"Santana - Smooth","artist":null,"timestamp":"1798459200500"}', $current->payload);
    }

    #[Test]
    public function it_asks_what_was_played_before(): void
    {
        $client = new FakeHttpClient(self::HISTORY);
        $past = $this->source($client)->history('wxyz');

        self::assertSame(['https://streaming-api.aiir.com/mounts/metadata/history/abcdefghijkvv?limit=100'], $client->urls());
        self::assertSame(
            ['12:00:00 Santana - Smooth', '11:55:45 Dido - Thank You'],
            array_map(static fn(PlayReport $report): string => "{$report->startedAt?->format('H:i:s')} {$report->artist} - {$report->title}", $past),
        );
        self::assertSame([true, null], [$past[0]->isPast, $past[0]->payload]);
    }

    #[Test]
    #[TestWith(['Santana - Smooth - Live', 'Smooth - Live'])]
    #[TestWith(['Smooth - Santana', 'Smooth'], 'the artist comes last')]
    #[TestWith(['Smooth', 'Smooth'], 'only the title')]
    #[TestWith(['Santana', 'Santana'], 'a song named after the artist')]
    public function it_takes_the_artist_out_of_the_title(string $text, string $title): void
    {
        $current = $this->source(new FakeHttpClient(json_encode([['title' => $text, 'artist' => 'Santana', 'timestamp' => 1798459200500]], JSON_THROW_ON_ERROR)))->latest('wxyz')->current;

        self::assertSame(['Santana', $title], [$current?->artist, $current?->title]);
    }

    #[Test]
    #[TestWith(['[]'])]
    #[TestWith(['[{"title": " - ", "timestamp": 1798459200500}]'])]
    public function it_may_not_say_what_is_playing(string $message): void
    {
        self::assertNull($this->source(new FakeHttpClient($message))->latest('wxyz')->current);
    }

    #[Test]
    #[TestWith(['{"title": "Santana - Smooth"}'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new AiirSource('abcdefghijkvv', new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['../x'])]
    #[TestWith(["abc\n"])]
    public function it_refuses_a_wrong_id(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AiirSource($id);
    }

    private function source(FakeHttpClient $client): AiirSource
    {
        return new AiirSource('abcdefghijkvv', new MessageFetcher($client));
    }
}
