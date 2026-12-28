<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\IcecastSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IcecastSourceTest extends TestCase
{
    #[Test]
    #[TestWith(['/live.mp3'])]
    #[TestWith(['live.mp3'])]
    public function it_finds_the_stream(string $mount): void
    {
        $client = new FakeHttpClient((string) file_get_contents(__DIR__ . '/../../fixtures/icecast-status.json'));
        $current = new IcecastSource('https://stream.example.com:8443/', $mount, new MessageFetcher($client))->latest('wxyz')->current;

        self::assertSame(['https://stream.example.com:8443/status-json.xsl'], $client->urls());
        self::assertNotNull($current);
        self::assertSame(['wxyz', 'icecast', 'Santana', 'Smooth'], [$current->station, $current->source, $current->artist, $current->title]);
        self::assertNull($current->startedAt);
        // Listeners and other streams are not saved.
        self::assertSame(
            '{"listenurl":"http://stream.example.com:8000/live.mp3","server_name":"WXYZ","server_type":"audio/mpeg","title":"Santana - Smooth"}',
            $current->payload,
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[Test]
    #[TestWith([['title' => 'Smooth', 'artist' => 'Santana'], 'Santana', 'Smooth'])]
    #[TestWith([['title' => 'Santana - Smooth', 'artist' => 'Santana'], 'Santana', 'Smooth'])]
    #[TestWith([['display-title' => 'Santana - Smooth'], 'Santana', 'Smooth'])]
    #[TestWith([['title' => 1999], null, '1999'])]
    #[TestWith([['title' => ' - '], null, null])]
    #[TestWith([[], null, null])]
    public function it_reads_the_names(array $fields, ?string $artist, ?string $title): void
    {
        $update = $this->latest(['source' => ['listenurl' => 'http://example.com/live', ...$fields]]);

        self::assertSame([$artist, $title, false], [$update->current?->artist, $update->current?->title, $update->isOffAir]);
    }

    /**
     * @param array<mixed> $stats
     */
    #[Test]
    #[TestWith([[]])]
    #[TestWith([['source' => null]])]
    #[TestWith([['source' => []]])]
    #[TestWith([['source' => ['listenurl' => 'http://example.com/other', 'title' => 'A']]])]
    #[TestWith([['source' => [['title' => 'No address'], 'text', null]]])]
    public function it_is_off_air_without_the_stream(array $stats): void
    {
        self::assertTrue($this->latest($stats)->isOffAir);
    }

    #[Test]
    public function it_refuses_another_message(): void
    {
        $this->expectException(UnreadableMessageException::class);

        new IcecastSource('http://example.com', 'live', new MessageFetcher(new FakeHttpClient('<html></html>')))->latest('wxyz');
    }

    #[Test]
    #[TestWith(['example.com', '/live'])]
    #[TestWith(['http://example.com', '/'])]
    public function it_refuses_a_wrong_address(string $server, string $mount): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IcecastSource($server, $mount);
    }

    /**
     * @param array<mixed> $stats
     */
    private function latest(array $stats): StationUpdate
    {
        $client = new FakeHttpClient(json_encode(['icestats' => $stats], JSON_THROW_ON_ERROR));

        return new IcecastSource('http://example.com', '/live', new MessageFetcher($client))->latest('wxyz');
    }
}
