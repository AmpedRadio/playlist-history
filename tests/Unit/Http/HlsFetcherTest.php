<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Http\HlsFetcher;
use AmpedRadio\PlaylistHistory\Http\HlsFile;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HlsFetcherTest extends TestCase
{
    #[Test]
    public function it_remembers_where_a_file_came_from_and_closes_it(): void
    {
        $body = Utils::streamFor('#EXTM3U');
        $client = new FakeHttpClient(new Response(302, ['Location' => 'https://a.example.net/b/c.m3u8']), new Response(200, [], $body));
        $file = $this->fetch($client);

        self::assertSame(['https://a.example.net/b/c.m3u8', '#EXTM3U', true], [$file->url->toString(), $file->contents, $file->isComplete]);
        self::assertSame(['my-app', 'identity'], [$client->requests[1]->getHeaderLine('User-Agent'), $client->requests[1]->getHeaderLine('Accept-Encoding')]);
        self::assertFalse($body->isReadable());
    }

    #[Test]
    public function it_stops_after_two_million_bytes(): void
    {
        $body = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static fn(int $length): string => str_repeat('a', $length)]);
        $file = $this->fetch(new FakeHttpClient(new Response(200, [], $body)));

        self::assertSame([2_000_000, false], [strlen($file->contents), $file->isComplete]);
    }

    #[Test]
    public function it_stops_when_the_time_is_up(): void
    {
        $body = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static function (): string {
            usleep(1_000);

            return '';
        }]);

        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('stream.example.com took more than 0.02 seconds.');

        $this->fetch(new FakeHttpClient(new Response(200, [], $body)), 0.02);
    }

    #[Test]
    public function it_reports_a_connection_that_breaks(): void
    {
        $body = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static fn(): never => throw new RuntimeException('Broken')]);

        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('The stream stopped.');

        $this->fetch(new FakeHttpClient(new Response(200, [], $body)));
    }

    #[Test]
    #[TestWith([0.0])]
    #[TestWith([NAN])]
    public function it_refuses_a_time_that_makes_no_sense(float $maxTime): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HlsFetcher(maxTime: $maxTime);
    }

    private function fetch(FakeHttpClient $client, float $maxTime = 5.0): HlsFile
    {
        return new HlsFetcher($client, 'my-app', $maxTime)->fetch('https://stream.example.com/live.m3u8', new UrlPolicy(['stream.example.com', '*.example.net']));
    }
}
