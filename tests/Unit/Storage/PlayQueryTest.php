<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlayNotFoundException;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What visitors of a site can send.
 */
final class PlayQueryTest extends TestCase
{
    #[Test]
    public function it_uses_the_first_eight_words(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], new PlayQuery('wxyz', text: 'A, a b  c d e f g h i j')->words());
        self::assertSame([], new PlayQuery('wxyz')->words());
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(["w\xFF"])]
    #[TestWith(["w\0"])]
    #[TestWith(['wxyz '])]
    public function it_refuses_a_station_that_can_not_be_one(string $station): void
    {
        $history = new PlaylistHistory(new MemoryPlayStorage());
        $refused = 0;

        foreach ([$history->recent(...), $history->nowPlaying(...), $history->stop(...), $history->categories(...), $history->applyRules(...), $history->linkSongs(...)] as $method) {
            try {
                $method($station);
            } catch (InvalidArgumentException) {
                $refused++;
            }
        }

        self::assertSame(6, $refused);
    }

    #[Test]
    #[TestWith(['-0001-01-01'])]
    #[TestWith(['0999-12-31'])]
    public function it_refuses_years_that_databases_do_not_know(string $time): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PlayQuery('wxyz', from: new DateTimeImmutable("{$time} UTC"));
    }

    #[Test]
    public function it_does_not_repeat_what_a_visitor_sent(): void
    {
        $this->expectException(PlayNotFoundException::class);
        $this->expectExceptionMessageIs('There is no play with this ID.');

        new PlaylistHistory(new MemoryPlayStorage())->hide('<b>x</b>');
    }
}
