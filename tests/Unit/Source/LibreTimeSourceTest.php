<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\LibreTimeSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LibreTimeSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $client = new FakeHttpClient($this->fixture());
        $current = new LibreTimeSource('https://wxyz.example.com/', new MessageFetcher($client))->latest('wxyz')->current;

        self::assertSame(['https://wxyz.example.com/api/live-info-v2?timezone=UTC&days=1&shows=1'], $client->urls());
        self::assertNotNull($current);
        self::assertSame(['wxyz', 'libretime', ItemType::Unknown, '3'], [$current->station, $current->source, $current->type, $current->category]);
        self::assertSame(['Santana', "Can't Stop", 'Supernatural'], [$current->artist, $current->title, $current->album]);
        self::assertSame(['Arista', 'USAR19900033', '812', 294.0], [$current->label, $current->isrc, $current->sourceTrackId, $current->duration]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        // It can still be cut short.
        self::assertNull($current->endedAt);
    }

    #[Test]
    public function it_does_not_save_files_and_users(): void
    {
        $payload = $this->latest($this->fixture())->current->payload ?? '';

        self::assertStringContainsString('"album_title":"Supernatural"', $payload);
        self::assertStringNotContainsString('private.mp3', $payload);
        self::assertStringNotContainsString('owner_id', $payload);
    }

    #[Test]
    public function it_reads_the_item_before(): void
    {
        $past = $this->latest($this->fixture())->past;

        self::assertCount(1, $past);
        self::assertSame(['Simon & Garfunkel', 'The Boxer', 'track', true], [$past[0]->artist, $past[0]->title, $past[0]->category, $past[0]->isPast]);
        self::assertSame(['11:55:00', '11:59:58', 298.0], [$past[0]->startedAt?->format('H:i:s'), $past[0]->endedAt?->format('H:i:s'), $past[0]->duration]);
        self::assertSame([null, null, null], [$past[0]->album, $past[0]->isrc, $past[0]->payload]);
    }

    #[Test]
    public function it_does_not_use_the_planned_end_of_an_item_that_was_cut_short(): void
    {
        $past = $this->latest(str_replace('11:59:58', '13:00:00', $this->fixture()))->past;

        self::assertSame(['The Boxer', null], [$past[0]->title, $past[0]->endedAt]);
    }

    /**
     * @param array<string, mixed> $current
     */
    #[Test]
    #[TestWith([['name' => 'Antenna 1 - Santana - Smooth', 'type' => 'webstream'], 'Antenna 1', 'Santana - Smooth'])]
    #[TestWith([['name' => 'Antenna 1 - ', 'type' => 'webstream'], null, 'Antenna 1'])]
    #[TestWith([['name' => ' - Morning show', 'type' => 'track'], null, 'Morning show'])]
    #[TestWith([['name' => ' - Morning show', 'metadata' => ['track_title' => '', 'artist_name' => '']], null, 'Morning show'])]
    #[TestWith([['name' => 'x', 'metadata' => ['track_title' => 'Santana - Smooth', 'artist_name' => null]], 'Santana', 'Smooth'])]
    #[TestWith([['name' => ' - '], null, null])]
    #[TestWith([[], null, null])]
    public function it_reads_items_that_are_not_files(array $current, ?string $artist, ?string $title): void
    {
        $update = $this->latest(json_encode(['station' => ['timezone' => 'UTC'], 'tracks' => ['current' => $current]], JSON_THROW_ON_ERROR));

        self::assertSame([$artist, $title], [$update->current?->artist, $update->current?->title]);
        self::assertSame([[], false], [$update->past, $update->isOffAir]);
    }

    #[Test]
    #[TestWith(['Europe/Paris'])]
    #[TestWith([''])]
    public function it_does_not_use_times_from_another_time_zone(string $timeZone): void
    {
        $update = $this->latest(str_replace('"timezone":"UTC"', "\"timezone\":\"{$timeZone}\"", $this->fixture()));

        self::assertSame(["Can't Stop", null, null], [$update->current?->title, $update->current?->startedAt, $update->current?->duration]);
        self::assertSame([], $update->past);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['You are not allowed to access this resource. '])]
    #[TestWith(['{"station":{}}'])]
    public function it_refuses_a_message_it_cannot_read(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->latest($message);
    }

    #[Test]
    #[TestWith(['wxyz.example.com'])]
    #[TestWith(['https://user:password@wxyz.example.com'])]
    public function it_refuses_an_address_that_can_not_be_one(string $server): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LibreTimeSource($server);
    }

    private function latest(string $message): StationUpdate
    {
        return new LibreTimeSource('https://wxyz.example.com', new MessageFetcher(new FakeHttpClient($message)))->latest('wxyz');
    }

    private function fixture(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/libretime.json');
    }
}
