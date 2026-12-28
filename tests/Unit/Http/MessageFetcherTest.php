<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Http;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MessageFetcherTest extends TestCase
{
    #[Test]
    public function it_says_who_is_asking(): void
    {
        $client = new FakeHttpClient('message');

        self::assertSame('message', new MessageFetcher($client, 'my-app')->fetch('https://example.com/now'));
        self::assertSame('my-app', $client->requests[0]->getHeaderLine('User-Agent'));
    }

    #[Test]
    #[TestWith([302])]
    #[TestWith([404])]
    #[TestWith([429])]
    #[TestWith([500])]
    public function it_needs_a_good_answer(int $status): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs("example.com answered with status {$status}.");

        new MessageFetcher(new FakeHttpClient(new Response($status)))->fetch('https://example.com/now');
    }

    #[Test]
    public function it_explains_a_failed_connection(): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('example.com could not be reached: Timed out');

        $failure = new ConnectException('Timed out', new Request('GET', 'https://example.com/now'));
        new MessageFetcher(new FakeHttpClient($failure))->fetch('https://example.com/now');
    }

    #[Test]
    public function it_refuses_an_answer_that_is_too_large(): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('example.com sent more than 5000000 bytes.');

        new MessageFetcher(new FakeHttpClient(str_repeat('x', 5_000_001)))->fetch('https://example.com/now');
    }
}
