<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Source\Id3Reader;
use AmpedRadio\PlaylistHistory\Tests\Id3;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class Id3ReaderTest extends TestCase
{
    #[Test]
    public function it_finds_every_tag_in_order(): void
    {
        $sound = Id3::tag(['TIT2' => "\3One"], ['TXXX' => "\3a\0b"]) . "sound ID3 sound ID3\4\0" . Id3::tag(['APIC' => str_repeat("\1", 300), 'TIT2' => "\3Two"]);

        self::assertSame([['TIT2' => 'One', 'TXXX:a' => 'b'], ['TIT2' => 'Two']], new Id3Reader()->read($sound));
    }

    #[Test]
    #[TestWith(["\0Beyonc\xE9"])]
    #[TestWith(["\0Beyonc\xC3\xA9"])]
    #[TestWith(["\1\xFF\xFEB\0e\0y\0o\0n\0c\0\xE9\0\0\0"])]
    #[TestWith(["\1\xFE\xFF\0B\0e\0y\0o\0n\0c\0\xE9"])]
    #[TestWith(["\2\0B\0e\0y\0o\0n\0c\0\xE9"])]
    #[TestWith(["\3Beyonc\xC3\xA9\0"])]
    public function it_reads_every_kind_of_text(string $contents): void
    {
        self::assertSame([['TPE1' => 'Beyoncé']], new Id3Reader()->read(Id3::tag(['TPE1' => $contents])));
    }

    #[Test]
    #[TestWith(["\3"])]
    #[TestWith(["\4"])]
    public function it_reads_a_length_in_the_older_way(string $version): void
    {
        $title = str_repeat('a', 199);

        self::assertSame([['TIT2' => $title, 'TPE1' => 'B']], new Id3Reader()->read("ID3{$version}\0\0\0\0\1\x5E" . "TIT2\0\0\0\xC8\0\0\3{$title}" . "TPE1\0\0\0\2\0\0\3B"));
    }

    #[Test]
    public function it_puts_a_transport_stream_back_together(): void
    {
        $tag = Id3::tag(['TIT2' => "\3" . str_repeat('Smooth ', 60), 'TPE1' => "\3Santana"]);
        $parts = str_split("\0\0\1\xBD\0\0\x84\x80\5\0\0\0\0\0" . $tag, 150);
        $stream = '';

        foreach ($parts as $number => $part) {
            // Sound in between, and extra bytes to fill up each packet.
            $stream .= "G\1\0\x10" . str_repeat("\xFF", 184);
            $stream .= 'G' . ($number === 0 ? "\x41" : "\1") . "\2\x30" . pack('C', 183 - strlen($part)) . str_repeat("\0", 183 - strlen($part)) . $part;
        }

        self::assertSame([['TIT2' => str_repeat('Smooth ', 60), 'TPE1' => 'Santana']], new Id3Reader()->read($stream));
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['G'])]
    #[TestWith(['ID3'])]
    #[TestWith(["ID3\4\0\0\0\0\0"])]
    #[TestWith(["ID3\4\0\0\0\0\0\x7F"])]
    #[TestWith(["ID3\4\0\0\0\0\0\x7FTIT2\0\0\0\x7F\0\0\3A"])]
    #[TestWith(["ID3\4\0\0\0\0\0\x7FTIT2\xFF\xFF\xFF\xFF\0\0\3A"])]
    #[TestWith(["ID3\2\0\0\0\0\0\x0ATT2\0\0\2\0A"])]
    #[TestWith(["ID3\4\0\0\0\0\0\x0ATIT2\0\0\0\0\0\0"])]
    public function it_ignores_what_only_looks_like_a_tag(string $sound): void
    {
        self::assertSame([], new Id3Reader()->read($sound));
    }

    #[Test]
    public function it_reads_a_tag_inside_another_only_once(): void
    {
        // Every tag says that the whole file belongs to it.
        $sound = str_repeat("ID3\x03\0\0\x00\x3D\0\0TIT2\x00\x0F\0\0\0\0", 50) . str_repeat('A', 1_100_000);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $tags = new Id3Reader()->read($sound);

        self::assertLessThanOrEqual(1, count($tags));
        self::assertLessThan(5_000_000, memory_get_peak_usage() - $before);
    }

    #[Test]
    public function it_leaves_out_a_text_that_is_too_long_for_a_name(): void
    {
        $tag = static fn(string $id, string $text): string => $id . pack('N', strlen($text) + 1) . "\0\0\3{$text}";
        $frames = $tag('TIT2', str_repeat('a', 10_001)) . $tag('TPE1', 'Santana');
        $size = strlen($frames);
        $sound = "ID3\x03\0\0" . chr($size >> 21 & 127) . chr($size >> 14 & 127) . chr($size >> 7 & 127) . chr($size & 127) . $frames;

        self::assertSame([['TPE1' => 'Santana']], new Id3Reader()->read($sound));
    }
}
