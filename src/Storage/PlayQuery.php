<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlainText;
use AmpedRadio\PlaylistHistory\Play\StationId;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use DateTimeImmutable;
use NoDiscard;

/**
 * Which plays to find. The newest always come first.
 */
final readonly class PlayQuery
{
    private const int LARGEST_PAGE = 500;

    private const int MOST_WORDS = 8;

    public ?DateTimeImmutable $from;

    public ?DateTimeImmutable $until;

    public string $text;

    /** @var list<string> The IDs of songs that have the text in their names in the song library. */
    public array $songIds;

    /**
     * @param DateTimeImmutable|null $from Plays that started at this time or later.
     * @param DateTimeImmutable|null $until Plays that started before this time.
     * @param string $text Words that must all be in the artist or title, as they were played or as the song library has them. Case and accents make no difference. Only the first eight are used.
     * @param list<ItemType> $types
     * @param int $limit From 1 to 500.
     * @param string|null $olderThan The ID of the last play on the previous page.
     * @param float|null $minimumPlayTime Leave out songs and unknown items that were over sooner, in seconds. Null uses the setting in HistoryConfig, and 0 shows them all.
     *
     * @throws InvalidArgumentException when the station, the limit or a time cannot be used
     */
    public function __construct(
        public string $station,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $until = null,
        string $text = '',
        public array $types = ItemType::PUBLIC,
        public bool $includeHidden = false,
        public int $limit = 50,
        public ?string $olderThan = null,
        public ?float $minimumPlayTime = null,
    ) {
        if ($limit < 1 || $limit > self::LARGEST_PAGE) {
            throw new InvalidArgumentException('The limit must be from 1 to ' . self::LARGEST_PAGE . '.');
        }

        if ($minimumPlayTime !== null && (! is_finite($minimumPlayTime) || $minimumPlayTime < 0.0)) {
            throw new InvalidArgumentException('minimumPlayTime may not be negative.');
        }

        StationId::check($station);
        $this->text = CleanText::from($text) ?? '';
        $this->songIds = [];
        $this->from = $from === null ? null : UtcTime::toSearch($from);
        $this->until = $until === null ? null : UtcTime::toSearch($until);
    }

    /**
     * The words of the text as they are saved, for storages. Every word costs time, and visitors can type a lot of them.
     *
     * @return list<string>
     */
    public function words(): array
    {
        $words = array_filter(explode(' ', PlainText::from($this->text)), static fn(string $word): bool => $word !== '');

        return array_slice(array_values(array_unique($words)), 0, self::MOST_WORDS);
    }

    /**
     * Also finds the plays of these songs, when their own names do not have the text. PlaylistHistory fills this in.
     *
     * Plays that were corrected by hand are left out, because those are shown with their own names.
     *
     * @param list<string> $ids
     */
    #[NoDiscard]
    public function withSongIds(array $ids): self
    {
        return clone($this, ['songIds' => $ids]);
    }

    #[NoDiscard]
    public function withMinimumPlayTime(float $seconds): self
    {
        return clone($this, ['minimumPlayTime' => $seconds]);
    }
}
