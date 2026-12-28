<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\StreamInfoFetcher;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class StreamInfoFetcherTest extends TestCase
{
    private const string URL = 'https://stream.example.com/live';

    #[Test]
    public function it_reads_the_first_text_and_hangs_up(): void
    {
        $body = Utils::streamFor('sound' . "\0" . 'sound' . "\2" . str_pad("StreamTitle='Smooth';", 32, "\0") . 'sound');
        $client = new FakeHttpClient(new Response(200, ['icy-metaint' => '5'], $body));

        self::assertSame("StreamTitle='Smooth';", $this->fetch($client));
        self::assertSame(['1', 'my-app'], [$client->requests[0]->getHeaderLine('Icy-MetaData'), $client->requests[0]->getHeaderLine('User-Agent')]);
        self::assertFalse($body->isReadable());
    }

    #[Test]
    public function it_follows_the_stream_to_hosts_that_are_listed(): void
    {
        $client = new FakeHttpClient(
            new Response(302, ['Location' => '/other']),
            new Response(307, ['Location' => 'https://a.example.net/live']),
            $this->stream("sound\1StreamTitle='A';"),
        );

        self::assertSame("StreamTitle='A';", $this->fetch($client));
        self::assertSame([self::URL, 'https://stream.example.com/other', 'https://a.example.net/live'], $client->urls());
    }

    #[Test]
    #[TestWith(['http://127.0.0.1/admin'])]
    #[TestWith(['https://a.example.net:8443/'])]
    #[TestWith(['http://a.example.net/live'])]
    #[TestWith(['file:///etc/passwd'])]
    public function it_does_not_follow_the_stream_anywhere_else(string $location): void
    {
        $client = new FakeHttpClient(new Response(302, ['Location' => $location]));

        try {
            $this->fetch($client);
            self::fail('It was followed.');
        } catch (SourceUnavailableException $exception) {
            self::assertStringStartsWith('The stream sent us to another address, which was not followed.', $exception->getMessage());
            self::assertCount(1, $client->requests);
        }
    }

    #[Test]
    public function it_gives_up_when_it_is_sent_on_forever(): void
    {
        $client = new FakeHttpClient(...array_fill(0, 10, new Response(302, ['Location' => self::URL])));

        try {
            $this->fetch($client);
            self::fail('It kept going.');
        } catch (SourceUnavailableException) {
            self::assertCount(6, $client->requests);
        }
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    #[TestWith(['9999999'])]
    #[TestWith(['many'])]
    public function it_refuses_an_address_that_does_not_say_what_is_playing(?string $interval): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->fetch(new FakeHttpClient(new Response(200, $interval === null ? [] : ['icy-metaint' => $interval], 'sound')));
    }

    #[Test]
    #[TestWith([404, 'stream.example.com answered with status 404.'])]
    #[TestWith([302, 'stream.example.com answered with status 302.'])]
    public function it_reports_a_failed_answer(int $status, string $message): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs($message);

        $this->fetch(new FakeHttpClient(new Response($status)));
    }

    #[Test]
    public function it_reports_a_server_that_cannot_be_reached(): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('stream.example.com could not be reached, or gave an answer that is not HTTP.');

        $this->fetch(new FakeHttpClient(new class ('secret details') extends RuntimeException implements ClientExceptionInterface {}));
    }

    #[Test]
    #[TestWith(['sou'])]
    #[TestWith(['sound'])]
    #[TestWith(["sound\2StreamTitle='"])]
    public function it_reports_a_stream_that_stops(string $body): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('The stream stopped.');

        $this->fetch(new FakeHttpClient($this->stream($body)));
    }

    #[Test]
    public function it_reports_a_connection_that_breaks(): void
    {
        $body = FnStream::decorate(Utils::streamFor(), ['read' => static fn(): never => throw new RuntimeException('Broken')]);

        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('The stream stopped.');

        $this->fetch(new FakeHttpClient(new Response(200, ['icy-metaint' => '5'], $body)));
    }

    #[Test]
    public function it_stops_listening_after_a_million_bytes(): void
    {
        $read = 0;
        $body = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static function (int $length) use (&$read): string {
            $read += $length;

            return str_repeat("\0", $length);
        }]);

        self::assertSame('', $this->fetch(new FakeHttpClient(new Response(200, ['icy-metaint' => '16000'], $body))));
        self::assertLessThan(1_001_000, $read);
    }

    #[Test]
    public function it_stops_listening_when_the_time_is_up(): void
    {
        $silent = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static function (): string {
            usleep(1_000);

            return '';
        }]);

        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('The stream sent too little in 0.02 seconds to know what is playing.');

        $this->fetch(new FakeHttpClient(new Response(200, ['icy-metaint' => '5'], $silent)), 0.02);
    }

    #[Test]
    public function it_says_nothing_when_the_stream_works_but_has_no_text_in_time(): void
    {
        $slow = FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static function (int $length): string {
            usleep(1_000);

            return str_repeat("\0", $length);
        }]);

        self::assertSame('', $this->fetch(new FakeHttpClient(new Response(200, ['icy-metaint' => '5'], $slow)), 0.05));
    }

    #[Test]
    #[TestWith([0.0])]
    #[TestWith([-1.0])]
    #[TestWith([NAN])]
    public function it_refuses_a_time_that_makes_no_sense(float $maxTime): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StreamInfoFetcher(maxTime: $maxTime);
    }

    private function fetch(FakeHttpClient $client, float $maxTime = 15.0): string
    {
        return new StreamInfoFetcher($client, 'my-app', $maxTime)->fetch(self::URL, new UrlPolicy(['stream.example.com', '*.example.net']));
    }

    private function stream(string $body): ResponseInterface
    {
        return new Response(200, ['icy-metaint' => '5'], $body);
    }
}
