<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Name\IsrcParser;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\VersionType;
use DateTimeImmutable;

/**
 * What a source said is playing, before it is compared with the history.
 *
 * Only the station, source and title are required. When all you have is "Artist - Title", pass it as the title:
 *
 *     new PlayReport(station: 'wxyz', source: 'icecast', title: 'Santana - Smooth');
 *
 * Text is cleaned here, because it can come from anywhere. Text that is too long is cut, and details that cannot
 * be right are left out, so that a play is not lost over them.
 */
final readonly class PlayReport
{
    private const int LONGEST_ID = 190;

    private const int LARGEST_PAYLOAD = 1_000_000;

    private const float LONGEST_DURATION = 604_800.0;

    public string $station;

    public string $source;

    public ?string $artist;

    public string $title;

    /** As it was sent, or empty when the source did not send an artist by itself. */
    public string $originalArtist;

    public string $originalTitle;

    public ?DateTimeImmutable $startedAt;

    public ?DateTimeImmutable $endedAt;

    /** In seconds. */
    public ?float $duration;

    public ?string $album;

    public ?string $label;

    public ?string $isrc;

    public ?string $category;

    public ?string $sourcePlayId;

    public ?string $sourceTrackId;

    public ?string $payload;

    /**
     * @param string $station Your own ID for the station.
     * @param string $source Your own name for where the report came from, such as "zetta".
     * @param ItemType $type Only when the source is clear about it. TypeRules looks at the category and length.
     * @param DateTimeImmutable|null $startedAt Only when the source said so. Otherwise the time of recording is used.
     * @param float|null $duration In seconds.
     * @param string|null $category The source's own word for the kind of item, such as "MUS".
     * @param string|null $sourcePlayId The source's ID for this one play. It must be different when the song is played again.
     * @param string|null $sourceTrackId The source's ID for the song or file.
     * @param string|null $payload The whole message as it was received, as UTF-8 text.
     * @param bool $isPast True for an entry from a history list, which is not playing any more.
     *
     * @throws InvalidArgumentException when the station, source or title is empty, or an ID is too long
     */
    public function __construct(
        string $station,
        string $source,
        string $title,
        ?string $artist = null,
        public ItemType $type = ItemType::Unknown,
        ?DateTimeImmutable $startedAt = null,
        ?DateTimeImmutable $endedAt = null,
        ?float $duration = null,
        ?string $album = null,
        ?string $label = null,
        ?string $isrc = null,
        ?string $category = null,
        ?string $sourcePlayId = null,
        ?string $sourceTrackId = null,
        ?string $payload = null,
        public bool $isPast = false,
    ) {
        $this->station = $this->id('station', $station) ?? throw new InvalidArgumentException('The station is empty.');
        $this->source = $this->id('source', $source) ?? throw new InvalidArgumentException('The source is empty.');
        $this->sourcePlayId = $this->id('sourcePlayId', $sourcePlayId);
        $this->sourceTrackId = $this->id('sourceTrackId', $sourceTrackId);
        $this->originalArtist = CleanText::from($artist) ?? '';
        $this->originalTitle = CleanText::from($title) ?? throw new InvalidArgumentException('The title is empty.');
        $split = new TrackNameParser()->split($this->originalTitle);
        // In "Smooth - Live", the second part is not a title.
        $isSplit = $this->originalArtist === '' && $split->artist !== null && VersionType::fromLabel($split->title ?? '') === null;
        $this->artist = $isSplit ? $split->artist : ($this->originalArtist === '' ? null : $this->originalArtist);
        $this->title = $isSplit ? $split->title ?? $this->originalTitle : $this->originalTitle;
        $this->startedAt = $this->time($startedAt);
        $this->endedAt = $this->time($endedAt);
        $this->duration = $duration > 0.0 && $duration <= self::LONGEST_DURATION ? round($duration, 3) : null;
        $this->album = CleanText::from($album);
        $this->label = CleanText::from($label);
        $this->isrc = $isrc === null ? null : new IsrcParser()->parse($isrc);
        $this->category = CleanText::from($category);
        $payload = $payload === null ? '' : str_replace("\0", '', mb_scrub($payload, 'UTF-8'));
        $this->payload = $payload === '' || strlen($payload) > self::LARGEST_PAYLOAD ? null : $payload;
    }

    private function id(string $name, ?string $value): ?string
    {
        $value = trim($value ?? '');

        if (mb_strlen($value) > self::LONGEST_ID || ! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new InvalidArgumentException("{$name} must be text of at most " . self::LONGEST_ID . ' characters.');
        }

        return $value === '' ? null : $value;
    }

    /**
     * Sources send zero, or the year 1, when they do not know the time.
     */
    private function time(?DateTimeImmutable $time): ?DateTimeImmutable
    {
        return $time === null || $time->getTimestamp() <= 86_400 || (int) $time->format('Y') > 9000 ? null : UtcTime::from($time);
    }
}
