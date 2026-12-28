<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\TritonSource;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TritonSourceTest extends TestCase
{
    #[Test]
    public function it_asks_what_is_playing(): void
    {
        $client = new FakeHttpClient($this->fixture());
        $current = $this->source($client)->latest('wxyz')->current;

        self::assertSame(['https://np.tritondigital.com/public/nowplaying?mountName=WXYZFMAAC&numberToFetch=3'], $client->urls());
        self::assertNotNull($current);
        self::assertSame(['wxyz', 'triton', ItemType::Unknown], [$current->station, $current->source, $current->type]);
        self::assertSame(['Santana & Beyoncé', 'Smooth', 'Supernatural'], [$current->artist, $current->title, $current->album]);
        self::assertSame(['Arista', 'USAR19900033', '812', 294.5], [$current->label, $current->isrc, $current->sourceTrackId, $current->duration]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        self::assertStringContainsString('"track_artist_name":"Santana & Beyoncé"', $current->payload ?? '');
        self::assertFalse($current->isPast);
    }

    #[Test]
    #[TestWith(['12:04:50', false])]
    #[TestWith(['12:05:00', true])]
    public function it_knows_when_the_newest_item_is_over(string $time, bool $isPast): void
    {
        $current = $this->source(new FakeHttpClient($this->fixture()), $time)->latest('wxyz')->current;

        self::assertSame(['Smooth', $isPast], [$current?->title, $current?->isPast]);
        self::assertNotNull($current?->payload);
    }

    #[Test]
    public function it_asks_what_was_played_before(): void
    {
        $client = new FakeHttpClient($this->fixture());
        $past = $this->source($client)->history('wxyz');

        self::assertSame(['https://np.tritondigital.com/public/nowplaying?mountName=WXYZFMAAC&numberToFetch=50'], $client->urls());
        self::assertSame(
            ['12:00:00 unknown Smooth 294.5', '11:59:30 ad Buy a car 30', '11:55:00 unknown Thank You 253'],
            array_map(static fn(PlayReport $report): string => "{$report->startedAt?->format('H:i:s')} {$report->type->value} {$report->title} {$report->duration}", $past),
        );
        self::assertSame([true, null], [$past[2]->isPast, $past[2]->payload]);
        // Names of fields that the station never filled in.
        self::assertSame([null, null], [$past[2]->album, $past[2]->isrc]);
    }

    #[Test]
    #[TestWith(['cue_time_duration', '294500', 294.5])]
    #[TestWith(['cue_time_duration', '253.5', 253.5])]
    #[TestWith(['cue_time_duration', '4:13', 253.0])]
    #[TestWith(['cue_time_duration', '01:04:13', 3853.0])]
    #[TestWith(['cue_time_duration', '300', null])]
    #[TestWith(['cue_time_duration', '0', null])]
    #[TestWith(['cue_time_duration', '-5000', null])]
    #[TestWith(['other', '294500', null])]
    public function it_reads_lengths(string $name, string $value, ?float $expected): void
    {
        $message = $this->message(['cue_title' => 'A', 'cue_time_start' => '1798372800000', $name => $value]);

        self::assertSame($expected, $this->source(new FakeHttpClient($message))->latest('wxyz')->current?->duration);
    }

    /**
     * @param array<string, string> $values
     */
    #[Test]
    #[TestWith([['cue_title' => ' ', 'cue_time_start' => '1798372800000']])]
    #[TestWith([['cue_title' => 'ENDBREAK', 'cue_time_start' => '1798372800000']])]
    #[TestWith([['cue_title' => 'A']])]
    #[TestWith([['cue_title' => 'A', 'cue_time_start' => 'now']])]
    #[TestWith([[]])]
    public function it_skips_an_item_without_a_name_or_time(array $values): void
    {
        self::assertNull($this->source(new FakeHttpClient($this->message($values)))->latest('wxyz')->current);
        self::assertSame([], $this->source(new FakeHttpClient($this->message($values)))->history('wxyz'));
    }

    #[Test]
    public function it_recognizes_talk(): void
    {
        $message = $this->message(['cue_title' => 'News', 'cue_time_start' => '1798372800000'], 'speech');

        self::assertSame(ItemType::Talk, $this->source(new FakeHttpClient($message))->latest('wxyz')->current?->type);
    }

    #[Test]
    public function it_does_not_call_a_station_off_air_when_there_is_nothing(): void
    {
        $update = $this->source(new FakeHttpClient('<nowplaying-info-list/>'))->latest('wxyz');

        self::assertSame([null, false], [$update->current, $update->isOffAir]);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['<html></html>'])]
    #[TestWith(['<nowplaying-info-list><nowplaying-info>'])]
    #[TestWith(['<!DOCTYPE a [<!ENTITY b SYSTEM "file:///etc/passwd">]><nowplaying-info-list>&b;</nowplaying-info-list>'])]
    public function it_refuses_a_message_it_cannot_read(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        $this->source(new FakeHttpClient($message))->latest('wxyz');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['wxyzfm'])]
    #[TestWith(['WXYZ&numberToFetch=1'])]
    #[TestWith(["WXYZ\n"])]
    public function it_refuses_a_name_that_can_not_be_one(string $mountName): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TritonSource($mountName);
    }

    private function source(FakeHttpClient $client, string $time = '12:01:00'): TritonSource
    {
        return new TritonSource('WXYZFMAAC', new MessageFetcher($client), new FakeClock($time));
    }

    private function fixture(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/triton.xml');
    }

    /**
     * @param array<string, string> $values
     */
    private function message(array $values, string $type = 'track'): string
    {
        $properties = '';

        foreach ($values as $name => $value) {
            $properties .= "<property name=\"{$name}\"><![CDATA[{$value}]]></property>";
        }

        return "<nowplaying-info-list><nowplaying-info type=\"{$type}\">{$properties}</nowplaying-info></nowplaying-info-list>";
    }
}
