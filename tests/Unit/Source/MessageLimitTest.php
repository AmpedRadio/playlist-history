<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\HlsPlaylist;
use AmpedRadio\PlaylistHistory\Source\ZettaReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Messages that are made to use up the time or memory.
 */
final class MessageLimitTest extends TestCase
{
    #[Test]
    public function it_refuses_json_that_is_too_large(): void
    {
        $this->expectException(UnreadableMessageException::class);
        $this->expectExceptionMessageIs('This is too large for a message from AzuraCast.');

        new AzuraCastReader()->read('wxyz', '{"is_online": true, "a": [' . str_repeat('[1],', 250_000) . '1]}');
    }

    #[Test]
    public function it_refuses_xml_that_is_too_large(): void
    {
        $this->expectException(UnreadableMessageException::class);
        $this->expectExceptionMessageIs('This is too large for a message from Zetta.');

        new ZettaReader()->read('wxyz', '<ZettaClipboard>' . str_repeat('<a/>', 250_000) . '</ZettaClipboard>');
    }

    #[Test]
    public function it_reads_a_playlist_full_of_spaces_quickly(): void
    {
        $jit = ini_set('pcre.jit', '0');
        $start = microtime(true);

        try {
            $playlist = HlsPlaylist::parse("#EXTM3U\r\n#" . str_repeat(' ', 100_000) . "x\r\n  a.aac  \r\n");
        } finally {
            ini_set('pcre.jit', (string) $jit);
        }

        self::assertSame(['a.aac'], $playlist->segments);
        self::assertLessThan(1.0, microtime(true) - $start);
    }
}
