<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Play;

use AmpedRadio\PlaylistHistory\Play\PlainText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlainTextTest extends TestCase
{
    #[Test]
    #[TestWith(['Beyoncé & JAY-Z', 'beyonce and jay z'])]
    #[TestWith(["Don't Stop!", 'dont stop'])]
    #[TestWith(['!!!', '!!!'])]
    public function it_ignores_case_accents_and_punctuation(string $text, string $expected): void
    {
        self::assertSame($expected, PlainText::from($text));
    }

    #[Test]
    #[TestWith(['ハハ', 'パパ'], 'Japanese')]
    #[TestWith(['दिन', 'दून'], 'Hindi')]
    #[TestWith(['ใกล้', 'ใกล'], 'Thai')]
    public function it_keeps_marks_that_make_another_letter(string $first, string $second): void
    {
        self::assertNotSame(PlainText::from($first), PlainText::from($second));
        self::assertStringNotContainsString(' ', PlainText::from($first));
    }
}
