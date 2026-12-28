<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Config\TitleFormat;
use AmpedRadio\PlaylistHistory\Config\TypeRules;
use DateTimeImmutable;
use NoDiscard;

/**
 * One item that was played on a station.
 *
 * `originalArtist` and `originalTitle` are exactly what the source sent. Only a better source can replace them.
 * `artist` and `title` start as the same names split apart, and can be corrected. All times are in UTC. Plays never change by themselves: every
 * method returns a new one, which still has to be saved.
 */
final readonly class Play
{
    /**
     * @param string $station Your own ID for the station.
     * @param string $source Where the names came from: the first source that reported it, or a better one.
     * @param DateTimeImmutable $lastSeenAt When a source last said that this was playing.
     * @param ItemType $type What it is taken for, after applying TypeRules or a correction.
     * @param ItemType $reportedType What the source itself said.
     * @param bool $startIsEstimated True when it is only known when the item was first noticed.
     * @param bool $endIsEstimated True when the end was worked out from the next item or the length.
     * @param float|null $duration The length of the item in seconds, as reported. It may have been cut short.
     * @param string|null $category The source's own word for the kind of item.
     * @param string|null $songId The song in your library, once it is known.
     * @param DateTimeImmutable|null $correctedAt When a person corrected it. Sources can then no longer change its details.
     * @param DateTimeImmutable|null $hiddenAt When it was hidden. It is kept, so that it is not added again.
     * @param string|null $payload The original message, for as long as those are kept.
     */
    public function __construct(
        public string $id,
        public string $station,
        public string $source,
        public ?string $artist,
        public string $title,
        public string $originalArtist,
        public string $originalTitle,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $lastSeenAt,
        public ItemType $type = ItemType::Unknown,
        public ItemType $reportedType = ItemType::Unknown,
        public bool $startIsEstimated = false,
        public ?DateTimeImmutable $endedAt = null,
        public bool $endIsEstimated = false,
        public ?float $duration = null,
        public ?string $album = null,
        public ?string $label = null,
        public ?string $isrc = null,
        public ?string $category = null,
        public ?string $sourcePlayId = null,
        public ?string $sourceTrackId = null,
        public ?string $songId = null,
        public ?DateTimeImmutable $correctedAt = null,
        public ?DateTimeImmutable $hiddenAt = null,
        public ?string $payload = null,
    ) {}

    /**
     * When it should end by its length, or null when the length is unknown.
     */
    public function expectedEnd(): ?DateTimeImmutable
    {
        return $this->duration === null ? null : UtcTime::add($this->startedAt, $this->duration);
    }

    /**
     * Fills in details that were missing. What is already known is kept, and so is everything a person corrected.
     *
     * @param bool $isBackup True when this play is from a better source. The kind of item and its length are then left alone, because those could hide or end it.
     */
    #[NoDiscard]
    public function withDetailsFrom(PlayReport $report, bool $isBackup = false): self
    {
        $changes = [];

        if (! $isBackup) {
            $changes['duration'] = $this->duration ?? $report->duration;
        }

        if ($this->source === $report->source) {
            $changes['sourcePlayId'] = $this->sourcePlayId ?? $report->sourcePlayId;
            $changes['sourceTrackId'] = $this->sourceTrackId ?? $report->sourceTrackId;
        }

        if ($this->correctedAt === null) {
            $changes += [
                'album' => $this->album ?? $report->album,
                'label' => $this->label ?? $report->label,
                'isrc' => $this->isrc ?? $report->isrc,
            ];
        }

        if ($this->correctedAt === null && ! $isBackup) {
            $changes += [
                'reportedType' => $this->reportedType === ItemType::Unknown ? $report->type : $this->reportedType,
                'category' => $this->category ?? $report->category,
            ];
        }

        return clone($this, $changes);
    }

    /**
     * Takes over what a better source says. What a person corrected is kept.
     *
     * @param bool $isSameItem False when it has other names for it. The details that were known are then wrong.
     */
    #[NoDiscard]
    public function replacedBy(PlayReport $report, bool $isSameItem): self
    {
        $changes = [
            'source' => $report->source,
            'originalArtist' => $report->originalArtist,
            'originalTitle' => $report->originalTitle,
            'sourcePlayId' => $report->sourcePlayId,
            'sourceTrackId' => $report->sourceTrackId,
            'duration' => $report->duration ?? ($isSameItem ? $this->duration : null),
            'payload' => $report->payload ?? ($isSameItem ? $this->payload : null),
        ];

        if ($this->correctedAt === null) {
            $changes += [
                'reportedType' => $isSameItem && $report->type === ItemType::Unknown ? $this->reportedType : $report->type,
                'album' => $report->album ?? ($isSameItem ? $this->album : null),
                'label' => $report->label ?? ($isSameItem ? $this->label : null),
                'isrc' => $report->isrc ?? ($isSameItem ? $this->isrc : null),
                'category' => $report->category ?? ($isSameItem ? $this->category : null),
            ];
        }

        return clone($this, $changes);
    }

    /**
     * Takes the names from the original text again, unless a person corrected the play.
     *
     * @param list<TitleFormat> $formats How the station writes its titles.
     */
    #[NoDiscard]
    public function namedBy(array $formats): self
    {
        $names = PlayNames::from($this->originalArtist, $this->originalTitle, $formats);

        return $this->correctedAt !== null || [$names->artist, $names->title] === [$this->artist, $this->title]
            ? $this
            : clone($this, ['artist' => $names->artist, 'title' => $names->title, 'songId' => null]);
    }

    #[NoDiscard]
    public function withSong(?string $songId): self
    {
        return clone($this, ['songId' => $songId]);
    }

    /**
     * Whether a song library can recognize it. Most sources do not say what kind of item it is, so unknown ones count too.
     */
    public function canBeSong(): bool
    {
        return $this->artist !== null && in_array($this->type, [ItemType::Song, ItemType::Unknown], true);
    }

    /**
     * Sets the type by the rules, unless a person corrected the play.
     */
    #[NoDiscard]
    public function sortedBy(TypeRules $rules): self
    {
        if ($this->correctedAt !== null) {
            return $this;
        }

        $sorted = clone($this, ['type' => $rules->typeOf($this->reportedType, $this->category, $this->duration, $this->originalTitle, $this->originalArtist)]);

        return $sorted->canBeSong() ? $sorted : $sorted->withSong(null);
    }

    #[NoDiscard]
    public function seenAt(DateTimeImmutable $time): self
    {
        return clone($this, ['lastSeenAt' => UtcTime::latest($this->lastSeenAt, $time)]);
    }

    #[NoDiscard]
    public function startingAt(DateTimeImmutable $time): self
    {
        return clone($this, ['startedAt' => $time, 'startIsEstimated' => false]);
    }

    #[NoDiscard]
    public function endingAt(DateTimeImmutable $time, bool $isEstimated): self
    {
        return clone($this, [
            'endedAt' => $time,
            'endIsEstimated' => $isEstimated,
            'lastSeenAt' => $this->lastSeenAt > $time ? $time : $this->lastSeenAt,
        ]);
    }

    #[NoDiscard]
    public function continuing(): self
    {
        return clone($this, ['endedAt' => null, 'endIsEstimated' => false]);
    }

    /**
     * Null leaves a value as it is, and empty text removes it. The title cannot be removed.
     */
    #[NoDiscard]
    public function withCorrection(DateTimeImmutable $time, ?string $artist, ?string $title, ?string $album, ?string $label, ?ItemType $type): self
    {
        $change = static fn(?string $new, ?string $old): ?string => $new === null ? $old : CleanText::from($new);

        return clone($this, [
            'artist' => $change($artist, $this->artist),
            'title' => $change($title, $this->title) ?? $this->title,
            'album' => $change($album, $this->album),
            'label' => $change($label, $this->label),
            'type' => $type ?? $this->type,
            'correctedAt' => $time,
        ]);
    }

    /**
     * @param DateTimeImmutable|null $time Null shows it again.
     */
    #[NoDiscard]
    public function withHiddenAt(?DateTimeImmutable $time): self
    {
        return clone($this, ['hiddenAt' => $time]);
    }

    #[NoDiscard]
    public function withoutPayload(): self
    {
        return clone($this, ['payload' => null]);
    }
}
