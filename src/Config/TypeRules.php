<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Config;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlainText;

/**
 * Decides what kind of item was played, from what the source said about it.
 *
 * The first of these that has an answer counts:
 *
 * 1. Your own `titles`, for sources that send nothing but a text.
 * 2. Your own `categories`.
 * 3. The type in the report.
 * 4. The default categories, which are words with only one meaning.
 * 5. The length. An item that is too short for a song is `Other`.
 *
 * Otherwise the type is unknown. Short codes are not in the defaults, because "NEW" can be news or new music, and
 * a wrong guess would hide a real song.
 */
final readonly class TypeRules
{
    public const array DEFAULT_CATEGORIES = [
        'song' => ItemType::Song,
        'songs' => ItemType::Song,
        'music' => ItemType::Song,
        'mus' => ItemType::Song,
        'ad' => ItemType::Ad,
        'ads' => ItemType::Ad,
        'advert' => ItemType::Ad,
        'adverts' => ItemType::Ad,
        'advertisement' => ItemType::Ad,
        'advertisements' => ItemType::Ad,
        'commercial' => ItemType::Ad,
        'commercials' => ItemType::Ad,
        'spot' => ItemType::Ad,
        'spots' => ItemType::Ad,
        'promo' => ItemType::Promo,
        'promos' => ItemType::Promo,
        'jingle' => ItemType::Jingle,
        'jingles' => ItemType::Jingle,
        'sweeper' => ItemType::Jingle,
        'sweepers' => ItemType::Jingle,
        'liner' => ItemType::Jingle,
        'liners' => ItemType::Jingle,
        'station id' => ItemType::Jingle,
        'station ids' => ItemType::Jingle,
        'legal id' => ItemType::Jingle,
        'legal ids' => ItemType::Jingle,
        'news' => ItemType::Talk,
        'weather' => ItemType::Talk,
        'traffic' => ItemType::Talk,
        'talk' => ItemType::Talk,
        'interview' => ItemType::Talk,
        'interviews' => ItemType::Talk,
        'psa' => ItemType::Other,
        'psas' => ItemType::Other,
        'public service announcement' => ItemType::Other,
        'public service announcements' => ItemType::Other,
        'sound effect' => ItemType::Other,
        'sound effects' => ItemType::Other,
    ];

    /** @var array<string, ItemType> By category, in plain words. */
    private array $categories;

    /** @var array<string, ItemType> By regular expression. */
    private array $titles;

    /**
     * @param array<ItemType> $categories The type of each of your categories, such as `['GOLD' => ItemType::Song]`. Case and punctuation make no difference. Use `ItemType::Unknown` to undo a default.
     * @param float $minimumSongLength Items with a shorter reported length, in seconds, are not songs, unless something else says so. 0 turns this off.
     * @param array<ItemType> $titles The type of items by their text, such as `['JINGLE -*' => ItemType::Jingle, '*wxyz.example*' => ItemType::Promo]`. `*` stands for any text, and case makes no difference. The first one that fits counts.
     *
     * @throws InvalidArgumentException when the length makes no sense, or a title would fit everything
     */
    public function __construct(
        array $categories = [],
        public float $minimumSongLength = 30.0,
        array $titles = [],
    ) {
        if (! is_finite($minimumSongLength) || $minimumSongLength < 0.0) {
            throw new InvalidArgumentException('minimumSongLength may not be negative.');
        }

        $plain = [];

        foreach ($categories as $category => $type) {
            $plain[PlainText::from((string) $category)] = $type;
        }

        $this->categories = $plain;
        $patterns = [];

        foreach ($titles as $title => $type) {
            $patterns[$this->pattern((string) $title)] = $type;
        }

        $this->titles = $patterns;
    }

    /**
     * @param ItemType $reported What the source itself said.
     * @param float|null $duration The reported length in seconds, not how long it was really played.
     * @param string $title As the source sent it. This can be "Artist - Title".
     * @param string $artist As the source sent it, or empty when it was not sent by itself.
     */
    public function typeOf(ItemType $reported, ?string $category, ?float $duration, string $title = '', string $artist = ''): ItemType
    {
        $name = PlainText::from($category ?? '');
        $type = $this->typeOfTitle($title, $artist) ?? $this->categories[$name] ?? ($reported === ItemType::Unknown ? self::DEFAULT_CATEGORIES[$name] ?? ItemType::Unknown : $reported);

        return $type === ItemType::Unknown && $duration !== null && $duration < $this->minimumSongLength ? ItemType::Other : $type;
    }

    /**
     * What a category stands for by itself, or unknown when there is no rule for it.
     */
    public function typeOfCategory(string $category): ItemType
    {
        return $this->typeOf(ItemType::Unknown, $category, duration: null);
    }

    private function typeOfTitle(string $title, string $artist): ?ItemType
    {
        return array_find($this->titles, static fn(ItemType $type, string $pattern): bool => preg_match($pattern, $title) === 1
            || ($artist !== '' && preg_match($pattern, "{$artist} - {$title}") === 1));
    }

    private function pattern(string $title): string
    {
        $title = CleanText::from($title) ?? '';

        if (trim($title, '* ') === '') {
            throw new InvalidArgumentException("The title \"{$title}\" would fit everything or nothing.");
        }

        $parts = preg_split('/\*+/', $title);

        return '/^' . implode('.*', array_map(static fn(string $part): string => preg_quote($part, '/'), $parts === false ? [$title] : $parts)) . '$/isuD';
    }
}
