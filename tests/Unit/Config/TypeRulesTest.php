<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Config;

use AmpedRadio\PlaylistHistory\Config\TypeRules;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlainText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TypeRulesTest extends TestCase
{
    #[Test]
    #[TestWith([ItemType::Unknown, null, null, ItemType::Unknown], 'nothing is known')]
    #[TestWith([ItemType::Unknown, 'COMMERCIAL', null, ItemType::Ad], 'a default category')]
    #[TestWith([ItemType::Unknown, 'Station-ID', 8.0, ItemType::Jingle], 'a category before the length')]
    #[TestWith([ItemType::Unknown, 'NEW', null, ItemType::Unknown], 'a code with more than one meaning')]
    #[TestWith([ItemType::Song, 'Commercial', null, ItemType::Song], 'the report before the defaults')]
    #[TestWith([ItemType::Song, 'gold', null, ItemType::Promo], 'your category before the report')]
    #[TestWith([ItemType::Unknown, '42', null, ItemType::Talk], 'a number as category')]
    #[TestWith([ItemType::Unknown, 'Spot', null, ItemType::Unknown], 'a default that was undone')]
    #[TestWith([ItemType::Unknown, 'Rock', 29.9, ItemType::Other], 'too short')]
    #[TestWith([ItemType::Unknown, 'Rock', 30.0, ItemType::Unknown], 'just long enough')]
    #[TestWith([ItemType::Song, null, 15.0, ItemType::Song], 'a short song')]
    public function it_uses_the_first_rule_that_fits(ItemType $reported, ?string $category, ?float $duration, ItemType $expected): void
    {
        $rules = new TypeRules(['GOLD' => ItemType::Promo, 42 => ItemType::Talk, 'spot' => ItemType::Unknown]);

        self::assertSame($expected, $rules->typeOf($reported, $category, $duration));
    }

    #[Test]
    #[TestWith(['JINGLE - Summer 04', '', ItemType::Jingle], 'the start')]
    #[TestWith(['jingle - summer', '', ItemType::Jingle], 'another case')]
    #[TestWith(['Jingle Bells', '', ItemType::Unknown], 'only part of the start')]
    #[TestWith(['Listen on WXYZ.example now', '', ItemType::Promo], 'in the middle')]
    #[TestWith(['WXYZ-example', '', ItemType::Unknown], 'a dot is a dot')]
    #[TestWith(['Summer 04', 'Jingle', ItemType::Jingle], 'the artist by itself')]
    #[TestWith(['Now Playing', 'WXYZ', ItemType::Other], 'only the title')]
    #[TestWith(['Now Playing Tonight', '', ItemType::Unknown], 'more than the whole title')]
    #[TestWith(['ÉMISSION du soir', '', ItemType::Talk], 'other letters')]
    #[TestWith(['Jingle - wxyz.example', '', ItemType::Jingle], 'the first one that fits')]
    #[TestWith(['100', '', ItemType::Song], 'a number')]
    #[TestWith(['', '', ItemType::Unknown], 'no title')]
    public function it_knows_items_by_their_title(string $title, string $artist, ItemType $expected): void
    {
        $rules = new TypeRules(titles: [
            'JINGLE -*' => ItemType::Jingle,
            '*wxyz.example*' => ItemType::Promo,
            'Now Playing' => ItemType::Other,
            'émission*' => ItemType::Talk,
            '100' => ItemType::Song,
        ]);

        self::assertSame($expected, $rules->typeOf(ItemType::Unknown, null, null, $title, $artist));
    }

    #[Test]
    public function it_believes_a_title_before_everything_else(): void
    {
        $rules = new TypeRules(['Gold' => ItemType::Song], titles: ['*wxyz*' => ItemType::Promo]);

        self::assertSame(ItemType::Promo, $rules->typeOf(ItemType::Song, 'Gold', 200.0, 'This is WXYZ'));
        self::assertSame(ItemType::Song, $rules->typeOfCategory('Gold'));
    }

    #[Test]
    public function it_stays_fast_with_many_stars(): void
    {
        $rules = new TypeRules(titles: [str_repeat('*a', 30) . '*b' => ItemType::Promo]);
        $start = microtime(true);

        self::assertSame(ItemType::Unknown, $rules->typeOf(ItemType::Unknown, null, null, str_repeat('a', 500)));
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['*'])]
    #[TestWith([' ** '])]
    public function it_refuses_a_title_that_fits_everything(string $title): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TypeRules(titles: [$title => ItemType::Promo]);
    }

    #[Test]
    public function it_can_ignore_the_length(): void
    {
        self::assertSame(ItemType::Unknown, new TypeRules(minimumSongLength: 0.0)->typeOf(ItemType::Unknown, null, 1.0));
    }

    #[Test]
    #[TestWith([-1.0])]
    #[TestWith([NAN])]
    public function it_refuses_a_length_that_makes_no_sense(float $length): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TypeRules(minimumSongLength: $length);
    }

    #[Test]
    public function it_can_find_every_default(): void
    {
        foreach (array_keys(TypeRules::DEFAULT_CATEGORIES) as $category) {
            self::assertSame($category, PlainText::from($category));
        }
    }
}
