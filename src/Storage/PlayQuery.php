<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use DateTimeImmutable;

/**
 * Which plays to find. The newest always come first.
 */
final readonly class PlayQuery
{
    private const int LARGEST_PAGE = 500;

    public ?DateTimeImmutable $from;

    public ?DateTimeImmutable $until;

    public string $text;

    /**
     * @param DateTimeImmutable|null $from Plays that started at this time or later.
     * @param DateTimeImmutable|null $until Plays that started before this time.
     * @param string $text Words that must all be in the artist or title. Case and accents make no difference.
     * @param list<ItemType> $types
     * @param int $limit From 1 to 500.
     * @param string|null $olderThan The ID of the last play on the previous page.
     *
     * @throws InvalidArgumentException when the limit is out of range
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
    ) {
        if ($limit < 1 || $limit > self::LARGEST_PAGE) {
            throw new InvalidArgumentException('The limit must be from 1 to ' . self::LARGEST_PAGE . '.');
        }

        $this->text = CleanText::from($text) ?? '';
        $this->from = $from === null ? null : UtcTime::from($from);
        $this->until = $until === null ? null : UtcTime::from($until);
    }
}
