<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\ZettaReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ZettaReaderTest extends TestCase
{
    #[Test]
    public function it_reads_the_full_format(): void
    {
        $update = new ZettaReader()->read('wxyz', $this->fixture('zetta-full'));
        $current = $update->current;

        self::assertNotNull($current);
        self::assertSame(['wxyz', 'zetta', ItemType::Song], [$current->station, $current->source, $current->type]);
        self::assertSame(['Santana & Beyoncé', 'Smooth', 'Supernatural'], [$current->artist, $current->title, $current->album]);
        self::assertSame(['Arista', 'USAR19900033', 'G1', 294.5], [$current->label, $current->isrc, $current->category, $current->duration]);
        self::assertSame(['5003', '812'], [$current->sourcePlayId, $current->sourceTrackId]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        self::assertStringContainsString('Beyoncé', $current->payload ?? '');
        self::assertSame(
            ['5001 song Dido Thank You', '5002 ad  Buy a car'],
            array_map(static fn(PlayReport $report): string => "{$report->sourcePlayId} {$report->type->value} {$report->artist} {$report->title}", $update->past),
        );
        self::assertSame([true, null, 'Spot'], [$update->past[1]->isPast, $update->past[1]->payload, $update->past[1]->category]);
    }

    #[Test]
    #[TestWith(['UTF-8', ''])]
    #[TestWith(['UTF-8', "\xEF\xBB\xBF"])]
    #[TestWith(['UTF-16LE', "\xFF\xFE"])]
    #[TestWith(['UTF-16LE', ''])]
    #[TestWith(['UTF-16BE', "\xFE\xFF"])]
    #[TestWith(['UTF-16BE', ''])]
    #[TestWith(['Windows-1252', ''])]
    public function it_reads_the_lite_format_in_any_encoding(string $encoding, string $mark): void
    {
        $message = str_replace('Rob Thomas', 'Beyoncé', $this->fixture('zetta-lite'));
        $update = new ZettaReader()->read('wxyz', $mark . mb_convert_encoding($message, $encoding, 'UTF-8'));
        $current = $update->current;

        self::assertNotNull($current);
        self::assertSame(['Santana & Beyoncé', 'Smooth', 'Supernatural'], [$current->artist, $current->title, $current->album]);
        self::assertSame([ItemType::Song, 294.5, '5003', '812'], [$current->type, $current->duration, $current->sourcePlayId, $current->sourceTrackId]);
        self::assertSame('2026-12-27 12:00:00', $current->startedAt?->format('Y-m-d H:i:s'));
        self::assertSame([], $update->past);
    }

    #[Test]
    #[TestWith(['<E StatusCode="1" T="A"/><E StatusCode="1" T="B"/>', 'A'], 'nothing says what has started')]
    #[TestWith(['<E StatusCode="2" T="A"/><E StatusCode="2" T="B"/><E StatusCode="1" T="C"/>', 'B'], 'the last one that started')]
    #[TestWith(['<E StatusCode="2" LastStarted="true" T="A"/><E StatusCode="2" T="B"/>', 'A'], 'Zetta says which')]
    #[TestWith(['<E Status="READY" T="A"/>', null], 'only what comes next')]
    #[TestWith(['<E Status="CURRENT" T=""/>', null], 'no title')]
    #[TestWith(['<LogEvent LogEventID="7" LastStarted="true"><Task Comment="Mode: Live"/></LogEvent>', null], 'a task')]
    #[TestWith(['', null], 'nothing at all')]
    public function it_finds_the_current_item(string $events, ?string $expected): void
    {
        $events = (string) preg_replace('/<E (.*?)T="(.*?)"\/>/', '<LogEvent $1><Asset Title="$2"/></LogEvent>', $events);
        $update = new ZettaReader()->read('wxyz', "<ZettaClipboard><LogEvents>{$events}</LogEvents></ZettaClipboard>");

        self::assertSame($expected, $update->current?->title);
        self::assertSame([], $update->past);
        self::assertFalse($update->isOffAir);
    }

    #[Test]
    #[TestWith(['AssetTypeName="Link"', ItemType::Other, 'Link'])]
    #[TestWith(['Type="SPOT"', ItemType::Ad, 'SPOT'])]
    #[TestWith(['AssetTypeName="Voice Track"', ItemType::Unknown, 'Voice Track'])]
    #[TestWith(['AssetTypeName="Song" Category="Gold"', ItemType::Song, 'Gold'])]
    #[TestWith(['', ItemType::Unknown, null])]
    public function it_knows_the_kind_of_item(string $attributes, ItemType $type, ?string $category): void
    {
        $current = $this->current('LogEventID="0"', "Title=\"A\" {$attributes}");

        self::assertSame([$type, $category, null], [$current?->type, $current?->category, $current?->sourcePlayId]);
    }

    #[Test]
    #[TestWith(['', 'TotalLength="160"', 160.0])]
    #[TestWith(['Duration="02:40"', '', 160.0])]
    #[TestWith(['Duration="1:02:40"', 'TotalLength="0"', 3760.0])]
    #[TestWith(['Duration="soon"', 'TotalLength="long"', null])]
    public function it_reads_the_length(string $event, string $asset, ?float $expected): void
    {
        self::assertSame($expected, $this->current($event, "Title=\"A\" {$asset}")?->duration);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['{"title": "A"}'])]
    #[TestWith(['<ZettaLite><LogEvent></ZettaLite>'])]
    #[TestWith(['<html><LogEvent/></html>'])]
    #[TestWith(['<?xml version="1.>0"?><ZettaLite/>'])]
    #[TestWith(['<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><ZettaLite><LogEvent><Asset Title="A"/></LogEvent></ZettaLite>'])]
    public function it_refuses_another_message(string $message): void
    {
        $this->expectException(UnreadableMessageException::class);

        new ZettaReader()->read('wxyz', $message);
    }

    private function current(string $event, string $asset): ?PlayReport
    {
        return new ZettaReader()->read('wxyz', "<ZettaLite><LogEvent {$event}><Asset {$asset}/></LogEvent></ZettaLite>")->current;
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/../../fixtures/{$name}.xml");
    }
}
