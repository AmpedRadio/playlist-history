<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Play;

use AmpedRadio\PlaylistHistory\Play\CleanText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CleanTextTest extends TestCase
{
    #[Test]
    #[TestWith(["Smooth\u{202E}\x1B[31m\u{200B}", 'Smooth[31m'])]
    #[TestWith(["\u{FEFF}\u{2060}=1+1\x08", '=1+1'])]
    #[TestWith(["Two\r\n lines\tand\u{00A0}spaces", 'Two lines and spaces'])]
    #[TestWith(["\u{200B}\x01", null])]
    #[TestWith(["Family 👨\u{200D}👩\u{200D}👧", "Family 👨\u{200D}👩\u{200D}👧"], 'emoji that are joined')]
    #[TestWith(["می\u{200C}خواهم", "می\u{200C}خواهم"], 'Persian')]
    public function it_removes_what_nobody_can_see(string $text, ?string $expected): void
    {
        self::assertSame($expected, CleanText::from($text));
    }
}
