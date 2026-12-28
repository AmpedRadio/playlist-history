<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\HlsFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\HlsSource;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use AmpedRadio\PlaylistHistory\Tests\Id3;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HlsSourceTest extends TestCase
{
    private const string URL = 'https://stream.example.com/live/master.m3u8?token=a';

    #[Test]
    public function it_has_one_time_limit_for_all_files(): void
    {
        $slow = static fn(): Response => new Response(200, [], FnStream::decorate(Utils::streamFor(), ['eof' => static fn(): bool => false, 'read' => static function (): string {
            usleep(5_000);

            return '';
        }]));
        $playlist = "#EXTM3U\n#EXTINF:5,\n1.aac\n#EXTINF:5,\n2.aac\n#EXTINF:5,\n3.aac\n";
        $client = new FakeHttpClient($playlist, $slow(), $slow(), $slow());
        $start = microtime(true);

        try {
            new HlsSource('https://stream.example.com/live.m3u8', fetcher: new HlsFetcher($client), maxTime: 0.2)->latest('wxyz');
            self::fail('It did not stop.');
        } catch (SourceUnavailableException) {
            self::assertEqualsWithDelta(0.2, microtime(true) - $start, 0.15);
            self::assertCount(2, $client->requests);
        }
    }

    #[Test]
    public function it_reads_the_newest_name_in_the_playlist_without_downloading_sound(): void
    {
        $client = new FakeHttpClient($this->playlist(
            '#EXTINF:10,title="Old",artist="A"',
            '1.aac',
            '#EXTINF:10,title="She Said \"Hi, You\"",artist="Santana, Everlast",url="song_spot=\"M\" MediaBaseId=\"7\" length=\"00:04:54\" secret=\"x\""',
            '2.aac',
        ));
        $current = $this->latest($client);

        self::assertSame(['hls', 'Santana, Everlast', 'She Said "Hi, You"', 294.0, 'M'], [$current?->source, $current?->artist, $current?->title, $current?->duration, $current?->category]);
        self::assertSame('{"title":"She Said \"Hi, You\"","artist":"Santana, Everlast","category":"M","duration":"294"}', $current?->payload);
        self::assertCount(1, $client->requests);
    }

    #[Test]
    public function it_takes_the_lowest_quality(): void
    {
        $client = new FakeHttpClient(
            "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=128000,CODECS=\"mp4a.40.2,x\"\nhigh.m3u8\n#EXT-X-STREAM-INF:AVERAGE-BANDWIDTH=1,BANDWIDTH=48000\r\n\r\n../low/index.m3u8?b=c\n#EXT-X-STREAM-INF:BANDWIDTH=96000\nmiddle.m3u8\n",
            $this->playlist('#EXTINF:10,title="Smooth",artist="Santana"', '1.aac'),
        );

        self::assertSame('Smooth', $this->latest($client)?->title);
        self::assertSame([self::URL, 'https://stream.example.com/low/index.m3u8?b=c'], $client->urls());
    }

    #[Test]
    public function it_reads_the_newest_date_range_that_has_started(): void
    {
        $current = $this->latest(new FakeHttpClient($this->playlist(
            '#EXT-X-DATERANGE:ID="2",START-DATE="2026-12-27T11:58:00.500Z",X-ARTIST="Santana",X-TITLE="Smooth",DURATION=294.5',
            '#EXT-X-DATERANGE:ID="1",START-DATE="2026-12-27T11:54:00Z",X-ARTIST="A",X-TITLE="Before"',
            '#EXT-X-DATERANGE:ID="3",START-DATE="2026-12-27T12:03:00Z",X-ARTIST="A",X-TITLE="Next"',
            '#EXT-X-DATERANGE:ID="4",START-DATE="2026-12-27T11:59:00Z",X-AD-ID="5"',
            '#EXTINF:10,no desc',
            '1.aac',
        )));

        self::assertSame(['Santana', 'Smooth', 294.5, '11:58:00.500', false], [$current?->artist, $current?->title, $current?->duration, $current?->startedAt?->format('H:i:s.v'), $current?->isPast]);
    }

    #[Test]
    public function it_knows_when_the_last_song_is_over(): void
    {
        $current = $this->latest(new FakeHttpClient($this->playlist(
            '#EXT-X-DATERANGE:ID="1",START-DATE="2026-12-27T11:50:00Z",X-TITLE="Smooth",DURATION=294.5',
            '#EXTINF:10,',
            '1.aac',
        )));

        self::assertTrue($current?->isPast);
    }

    #[Test]
    public function it_reads_the_newest_tag_in_the_sound(): void
    {
        $client = new FakeHttpClient(
            $this->playlist('#EXTINF:10,no desc', '1.aac', '#EXTINF:10,no desc', '2.aac', '#EXTINF:10,no desc', '3.aac'),
            Id3::tag(['PRIV' => 'com.apple.streaming.transportStreamTimestamp']) . 'sound',
            Id3::tag(['TIT2' => "\3Old"]) . 'sound' . Id3::tag([
                'TIT2' => "\3Smooth", 'TPE1' => "\3Santana\0Rob Thomas", 'TALB' => "\3Supernatural", 'TPUB' => "\3Arista", 'TSRC' => "\3USAR19900033", 'TLEN' => "\3" . '294500',
            ]),
        );
        $current = $this->latest($client);

        self::assertSame(
            ['Santana, Rob Thomas', 'Smooth', 'Supernatural', 'Arista', 'USAR19900033', 294.5, null],
            [$current?->artist, $current?->title, $current?->album, $current?->label, $current?->isrc, $current?->duration, $current?->startedAt],
        );
        self::assertSame(['https://stream.example.com/live/3.aac', 'https://stream.example.com/live/2.aac'], array_slice($client->urls(), 1));
    }

    #[Test]
    public function it_reads_what_triton_adds(): void
    {
        $playlist = $this->playlist('#EXTINF:10,Station - Slogan', '1.aac');
        $ad = Id3::tag(['TXXX' => "\3cue_type\0ad", 'TIT2' => "\3Buy a car"], ['TXXX' => "\3cue_time_start\0" . '1798372790000']);
        $break = Id3::tag(['TXXX' => "\3ad_type\0endbreak", 'TIT2' => "\3Station"]);
        $current = $this->latest(new FakeHttpClient($playlist, $ad));

        self::assertSame([ItemType::Ad, 'Buy a car', '1798372790'], [$current?->type, $current?->title, $current?->startedAt?->format('U')]);
        self::assertNull($this->latest(new FakeHttpClient($this->playlist('#EXTINF:10,', '1.aac'), $break)));
    }

    #[Test]
    #[TestWith(['Santana - Smooth', 'Smooth'])]
    #[TestWith(['no desc', null])]
    #[TestWith(['', null])]
    #[TestWith([' - ', null])]
    #[TestWith(['comment="adswizzContext=abc"', null])]
    public function it_uses_the_plain_text_when_there_is_nothing_else(string $text, ?string $title): void
    {
        self::assertSame($title, $this->latest(new FakeHttpClient($this->playlist("#EXTINF:10,{$text}", '1.aac'), 'sound'))?->title);
    }

    #[Test]
    public function it_believes_a_playlist_that_says_nothing_is_playing(): void
    {
        self::assertNull($this->latest(new FakeHttpClient($this->playlist('#EXTINF:10,title="",artist=" "', '1.aac'))));
    }

    #[Test]
    public function it_leaves_out_an_error_page(): void
    {
        $tag = Id3::tag(['TIT2' => "\3Smooth", 'TALB' => "\3<!DOCTYPE HTML><html><title>403 Forbidden</title></html>"]);
        $current = $this->latest(new FakeHttpClient($this->playlist('#EXTINF:10,', '1.aac'), $tag));

        self::assertSame(['Smooth', null], [$current?->title, $current?->album]);
    }

    #[Test]
    public function it_looks_through_as_many_pieces_as_you_ask_for(): void
    {
        $lines = [];

        for ($piece = 1; $piece <= 6; $piece++) {
            array_push($lines, '#EXTINF:5,', "{$piece}.aac");
        }

        $few = new FakeHttpClient($this->playlist(...$lines), ...array_fill(0, 6, 'sound'));
        $many = new FakeHttpClient($this->playlist(...$lines), ...array_fill(0, 6, 'sound'));
        $this->latest($few);
        $this->latest($many, 5);

        self::assertSame([4, 6], [count($few->requests), count($many->requests)]);
    }

    #[Test]
    public function it_does_not_mind_a_piece_that_is_gone(): void
    {
        $playlist = $this->playlist('#EXTINF:10,', '1.aac', '#EXTINF:10,', '2.aac');

        self::assertSame('Smooth', $this->latest(new FakeHttpClient($playlist, new Response(404), Id3::tag(['TIT2' => "\3Smooth"])))?->title);

        $this->expectException(SourceUnavailableException::class);
        $this->latest(new FakeHttpClient($playlist, new Response(404), new Response(404)));
    }

    #[Test]
    #[TestWith(['http://127.0.0.1/admin'])]
    #[TestWith(['http://stream.example.com/1.aac'])]
    #[TestWith(['//evil.example/1.aac'])]
    #[TestWith(['file:///etc/passwd'])]
    public function it_does_not_follow_a_playlist_to_other_hosts(string $url): void
    {
        foreach (["#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1\n{$url}", $this->playlist('#EXTINF:10,', $url)] as $playlist) {
            $client = new FakeHttpClient($playlist);

            try {
                $this->latest($client);
                self::fail('It was followed.');
            } catch (SourceUnavailableException) {
                self::assertCount(1, $client->requests);
            }
        }
    }

    #[Test]
    public function it_follows_a_playlist_to_hosts_that_are_listed(): void
    {
        $client = new FakeHttpClient($this->playlist('#EXTINF:10,', 'https://a.example.net/1.aac'), Id3::tag(['TIT2' => "\3Smooth"]));

        self::assertSame('Smooth', $this->latest($client)?->title);
    }

    #[Test]
    public function it_does_not_download_encrypted_sound(): void
    {
        $client = new FakeHttpClient($this->playlist('#EXT-X-KEY:METHOD=AES-128,URI="key"', '#EXTINF:10,Santana - Smooth', '1.aac'));

        self::assertSame('Smooth', $this->latest($client)?->title);
        self::assertCount(1, $client->requests);
    }

    #[Test]
    #[TestWith(['<html></html>'])]
    #[TestWith([''])]
    #[TestWith(["#EXTM3U\n#EXTINF:10,title=\"Smooth\"\n1.aac\n#EXT-X-ENDLIST"])]
    #[TestWith(["#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1\nmaster.m3u8"])]
    public function it_refuses_what_is_not_a_live_playlist(string $contents): void
    {
        $this->expectException(str_contains($contents, 'STREAM-INF') ? SourceUnavailableException::class : UnreadableMessageException::class);

        $this->latest(new FakeHttpClient($contents, new Response(404)));
    }

    #[Test]
    public function it_refuses_a_playlist_that_is_too_large(): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->latest(new FakeHttpClient("#EXTM3U\n" . str_repeat("#EXTINF:10,\n1.aac\n", 120_000)));
    }

    #[Test]
    #[TestWith(['stream.example.com/live.m3u8', 3])]
    #[TestWith(['https://user:password@stream.example.com/live.m3u8', 3])]
    #[TestWith(['/etc/passwd', 3])]
    #[TestWith([self::URL, 0])]
    #[TestWith([self::URL, 21])]
    public function it_refuses_settings_that_make_no_sense(string $url, int $pieces): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HlsSource($url, pieces: $pieces);
    }

    private function latest(FakeHttpClient $client, int $pieces = 3): ?PlayReport
    {
        return new HlsSource(self::URL, ['*.example.net'], $pieces, new HlsFetcher($client), new FakeClock('12:00:00'))->latest('wxyz')->current;
    }

    private function playlist(string ...$lines): string
    {
        return implode("\n", ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:10', ...$lines, '']);
    }
}
