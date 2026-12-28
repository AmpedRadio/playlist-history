<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Config;

use AmpedRadio\PlaylistHistory\Config\TitleFormat;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TitleFormatTest extends TestCase
{
    #[Test]
    #[TestWith(['Deep Disco - {artist} - {title}', 'DEEP DISCO - Nando Fortunato - Nobody', 'Nando Fortunato', 'Nobody'])]
    #[TestWith(['Deep Disco - {artist} - {title}', 'Deep Disco - Nando Fortunato - Nobody - Dub Mix', 'Nando Fortunato', 'Nobody - Dub Mix'])]
    #[TestWith(['Song*{title}*{artist}*{anything}', 'Song*SAPPHIRE*ED SHEERAN*2025*9d138dac', 'ED SHEERAN', 'SAPPHIRE'])]
    #[TestWith(['{title} by {artist} - {anything}walmradio.com', 'Just For A Thrill by Nancy Wilson - Classic Vinyl on walmradio.com', 'Nancy Wilson', 'Just For A Thrill'])]
    #[TestWith(['{title} | FM4 Soundpark Sessions', 'BEX - Bounce | FM4 Soundpark Sessions', null, 'BEX - Bounce'])]
    #[TestWith(['Радио - {title}', 'РАДИО - Кино', null, 'Кино'])]
    public function it_takes_the_names_out_of_the_text(string $format, string $text, ?string $artist, string $title): void
    {
        $names = new TitleFormat($format)->read($text);

        self::assertSame([$artist, $title], [$names?->artist, $names?->title]);
    }

    #[Test]
    #[TestWith(['Santana - Smooth'])]
    #[TestWith(['Deep Disco'])]
    #[TestWith(['Deep Disco - News'])]
    #[TestWith(['Now on Deep Disco - Santana - Smooth'])]
    public function it_leaves_text_in_another_format_alone(string $text): void
    {
        self::assertNull(new TitleFormat('Deep Disco - {artist} - {title}')->read($text));
    }

    #[Test]
    #[TestWith(['Deep Disco', 'needs {title} once'])]
    #[TestWith(['{title} - {title}', 'needs {title} once'])]
    #[TestWith(['{artist} - {artist} - {title}', 'may only use {artist} once'])]
    #[TestWith(['{artist} - {name} - {title}', 'may only use {artist}, {title} and {anything}'])]
    #[TestWith(['{artist} {title}', 'needs text between two parts, to know where one ends'])]
    #[TestWith(['{anything}-{anything}-{anything}-{title}', 'may only use {anything} twice'])]
    public function it_refuses_a_format_that_cannot_work(string $format, string $problem): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs("The title format \"{$format}\" {$problem}.");

        new TitleFormat($format);
    }
}
