<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\StreamInfoFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\StreamSource;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StreamSourceTest extends TestCase
{
    #[Test]
    #[TestWith(["StreamTitle='Santana - Smooth';", 'Santana', 'Smooth'])]
    #[TestWith(["StreamTitle='Santana - Smooth'", 'Santana', 'Smooth'])]
    #[TestWith(["StreamTitle='Sparque - Let's Go Dancin'';", 'Sparque', "Let's Go Dancin'"])]
    #[TestWith(["StreamTitle='Sparque - Let's Go Dancin'';StreamUrl='';", 'Sparque', "Let's Go Dancin'"])]
    #[TestWith(["StreamTitle='A - It's; B';StreamUrl='https://example.com/a.jpg?b=c';", 'A', "It's; B"])]
    #[TestWith(["StreamTitle='Beyonc\xE9 - Halo';", 'Beyoncé', 'Halo'])]
    #[TestWith(["StreamTitle='Smooth';StreamUrl='&artist=&album=Supernatural';", null, 'Smooth'])]
    #[TestWith(["StreamTitle='x';StreamUrl='artist=Simon%20%26%20Garfunkel&title=The%20Boxer';", 'Simon & Garfunkel', 'The Boxer'])]
    public function it_reads_the_names(string $text, ?string $artist, string $title): void
    {
        $current = $this->latest($text)->current;

        self::assertNotNull($current);
        self::assertSame(['wxyz', 'stream', $artist, $title], [$current->station, $current->source, $current->artist, $current->title]);
        self::assertSame([ItemType::Unknown, null], [$current->type, $current->startedAt]);
    }

    #[Test]
    #[TestWith(['294000', 294.0])]
    #[TestWith(['294', 294.0])]
    #[TestWith(['0', null])]
    #[TestWith(['4:54', null])]
    #[TestWith(['999999999999', null])]
    public function it_reads_the_album_and_length(string $duration, ?float $expected): void
    {
        $current = $this->latest("StreamTitle='Santana - Smooth';StreamUrl='&artist=Santana&title=Smooth&album=Supernatural&duration={$duration}';")->current;

        self::assertSame(['Supernatural', $expected], [$current?->album, $current?->duration]);
    }

    #[Test]
    public function it_recognizes_an_ad_and_only_keeps_what_it_reads(): void
    {
        $current = $this->latest("StreamTitle='Buy a car';StreamUrl='';adw_ad='true';track_info='secret';")->current;

        self::assertSame(ItemType::Ad, $current?->type);
        self::assertSame('{"StreamTitle":"Buy a car","StreamUrl":"","adw_ad":"true"}', $current->payload);
    }

    #[Test]
    #[TestWith(["StreamTitle='';StreamUrl='';"])]
    #[TestWith(["StreamTitle=' - ';"])]
    #[TestWith(["StreamTitle='*** ';json='{}';"])]
    #[TestWith(["StreamUrl='https://example.com';"])]
    #[TestWith(['StreamTitle'])]
    public function it_ignores_a_text_without_a_name(string $text): void
    {
        $update = $this->latest($text);

        self::assertNull($update->current);
        self::assertFalse($update->isOffAir);
    }

    #[Test]
    #[TestWith(['http://stream.example.com:8000/live'])]
    #[TestWith(['http://[2001:db8::1]:8000/'])]
    #[TestWith(['HTTPS://Stream.Example.com/live?a=b'])]
    public function it_accepts_the_address_of_a_stream(string $url): void
    {
        self::assertNotNull($this->latest("StreamTitle='A';", $url)->current);
    }

    #[Test]
    #[TestWith(['stream.example.com/live'])]
    #[TestWith(['ftp://stream.example.com/live'])]
    #[TestWith(['https://user:password@stream.example.com/live'])]
    #[TestWith(['/etc/passwd'])]
    #[TestWith([''])]
    public function it_refuses_anything_else(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StreamSource($url);
    }

    private function latest(string $text, string $url = 'https://stream.example.com/live'): StationUpdate
    {
        $length = intdiv(strlen($text) + 15, 16);
        $client = new FakeHttpClient(new Response(200, ['icy-metaint' => '5'], 'sound' . pack('C', $length) . str_pad($text, $length * 16, "\0")));

        return new StreamSource($url, fetcher: new StreamInfoFetcher($client))->latest('wxyz');
    }
}
