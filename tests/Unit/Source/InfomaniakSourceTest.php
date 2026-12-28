<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\InfomaniakSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InfomaniakSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_and_was_playing(): void
    {
        $client = new FakeHttpClient(<<<'JSON'
            {"status": "success", "data": [
                {"duration": 240, "date": 1798458700, "microtime": 1798458700.1, "title": "Moby - Porcelain", "cover": null},
                {"duration": 5, "date": 1798458940, "microtime": 1798458940.1, "title": " -", "cover": null},
                {"duration": 0, "date": 1798458945, "microtime": 1798458945.1, "title": "Dido - Thank You", "cover": null},
                {"duration": 7, "date": 1798459200, "microtime": 1798459200.25, "title": "Santana - Smooth", "cover": null}
            ]}
            JSON);
        $update = new InfomaniakSource(8220, new MessageFetcher($client))->latest('wxyz');
        $current = $update->current;

        self::assertSame(['https://inspector.media.infomaniak.com/1/8220/metadata'], $client->urls());
        self::assertSame(['wxyz', 'infomaniak', 'Santana', 'Smooth', null], [$current?->station, $current?->source, $current?->artist, $current?->title, $current?->duration]);
        self::assertSame(['12:00:00', null, false], [$current?->startedAt?->format('H:i:s'), $current?->endedAt, $current?->isPast]);
        self::assertSame('{"title":"Santana - Smooth","date":"1798459200","microtime":"1798459200.25"}', $current?->payload);
        self::assertSame(
            ['11:51:40-11:55:40 Porcelain', '11:55:45- Thank You'],
            array_map(static fn(PlayReport $past): string => "{$past->startedAt?->format('H:i:s')}-{$past->endedAt?->format('H:i:s')} {$past->title}", $update->past),
        );
    }

    #[Test]
    public function it_only_says_when_the_last_song_ended_while_there_is_no_name(): void
    {
        $update = new InfomaniakSource(8220, new MessageFetcher(new FakeHttpClient(<<<'JSON'
            {"data": [
                {"duration": 255, "date": 1798458945, "title": "Dido - Thank You"},
                {"duration": 200, "date": 1798459200, "title": "Santana - Smooth"},
                {"duration": 0, "date": 1798459400, "title": " -"}
            ]}
            JSON)))->latest('wxyz');

        self::assertNull($update->current);
        self::assertSame(['Smooth'], array_column($update->past, 'title'));
        self::assertSame('12:03:20', $update->past[0]->endedAt?->format('H:i:s'));
    }

    #[Test]
    #[TestWith([-5])]
    #[TestWith([90_000])]
    #[TestWith(['x'])]
    public function it_ignores_a_length_that_cannot_be_right(int|string $duration): void
    {
        $item = ['duration' => $duration, 'date' => 1798459200, 'title' => 'Santana - Smooth'];
        $update = new InfomaniakSource(8220, new MessageFetcher(new FakeHttpClient(json_encode(['data' => [$item, ['title' => '-']]], JSON_THROW_ON_ERROR))))->latest('wxyz');

        self::assertNull($update->past[0]->endedAt);
    }

    #[Test]
    public function it_may_not_say_what_is_playing(): void
    {
        $update = new InfomaniakSource(8220, new MessageFetcher(new FakeHttpClient('{"status": "success", "data": []}')))->latest('wxyz');

        self::assertSame([null, []], [$update->current, $update->past]);
    }

    #[Test]
    #[TestWith(['{"result": "error"}'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new InfomaniakSource(8220, new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    #[Test]
    #[TestWith([0])]
    #[TestWith([-1])]
    public function it_refuses_a_wrong_id(int $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InfomaniakSource($id);
    }
}
