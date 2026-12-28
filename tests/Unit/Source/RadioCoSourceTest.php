<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RadioCoSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $message = (string) file_get_contents(__DIR__ . '/../../fixtures/radio-co-status.json');
        $client = new FakeHttpClient($message);
        $update = $this->source($client)->latest('wxyz');
        $current = $update->current;

        self::assertSame(['https://public.radio.co/stations/s7ee52dd88/status'], $client->urls());
        self::assertNotNull($current);
        self::assertSame(['wxyz', 'radio.co', 'Santana', 'Smooth'], [$current->station, $current->source, $current->artist, $current->title]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        self::assertSame([$message, false], [$current->payload, $current->isPast]);
        self::assertSame([], $update->past);
    }

    #[Test]
    public function it_asks_what_was_played_before(): void
    {
        $client = new FakeHttpClient((string) file_get_contents(__DIR__ . '/../../fixtures/radio-co-history.json'));
        $past = $this->source($client)->history('wxyz');

        self::assertSame(['https://public.radio.co/stations/s7ee52dd88/history'], $client->urls());
        self::assertSame(
            ['12:00:00 Smooth', '11:55:45 Thank You', '11:51:45 Porcelain'],
            array_map(static fn(PlayReport $report): string => "{$report->startedAt?->format('H:i:s')} {$report->title}", $past),
        );
        self::assertTrue($past[0]->isPast);
    }

    #[Test]
    public function it_knows_when_a_station_is_off_air(): void
    {
        $update = $this->source(new FakeHttpClient('{"status": "offline", "current_track": {"title": "Old"}}'))->latest('wxyz');

        self::assertSame([true, null], [$update->isOffAir, $update->current]);
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['yesterday'])]
    #[TestWith(['2026-12-27 12:00:00'])]
    #[TestWith(['2026-12-27T99:00:00Z'])]
    public function it_does_not_guess_a_time(?string $time): void
    {
        $track = ['title' => 'Dido - Thank You', 'start_time' => $time];
        $source = $this->source(new FakeHttpClient(
            json_encode(['status' => 'online', 'current_track' => $track], JSON_THROW_ON_ERROR),
            json_encode(['tracks' => [$track]], JSON_THROW_ON_ERROR),
        ));
        $current = $source->latest('wxyz')->current;

        self::assertSame(['Thank You', null], [$current?->title, $current?->startedAt]);
        self::assertSame([], $source->history('wxyz'));
    }

    #[Test]
    public function it_may_not_say_what_is_playing(): void
    {
        $update = $this->source(new FakeHttpClient('{"status": "online", "current_track": null}'))->latest('wxyz');

        self::assertSame([false, null], [$update->isOffAir, $update->current]);
    }

    #[Test]
    public function it_refuses_another_message(): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->source(new FakeHttpClient('{"errors": []}'))->latest('wxyz');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['../x'])]
    #[TestWith(["s7ee52dd88\n"])]
    public function it_refuses_a_wrong_id(string $stationId): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RadioCoSource($stationId);
    }

    private function source(FakeHttpClient $client): RadioCoSource
    {
        return new RadioCoSource('s7ee52dd88', new MessageFetcher($client));
    }
}
