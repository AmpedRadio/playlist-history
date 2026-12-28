<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Config\TitleFormat;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;

/**
 * The artist and title, taken from the text that a source sent.
 *
 * @internal
 */
final readonly class PlayNames
{
    public function __construct(
        public ?string $artist,
        public string $title,
    ) {}

    /**
     * @param string $originalArtist Empty when the source did not send an artist by itself.
     * @param list<TitleFormat> $formats The first one that fits is used. Without one, "Artist - Title" is expected.
     */
    public static function from(string $originalArtist, string $originalTitle, array $formats = []): self
    {
        $text = $originalArtist === '' ? $originalTitle : "{$originalArtist} - {$originalTitle}";

        foreach ($formats as $format) {
            $names = $format->read($text);

            if ($names !== null) {
                return $names->artist === null ? self::split($names->title) : $names;
            }
        }

        return $originalArtist === '' ? self::split($originalTitle) : new self($originalArtist, $originalTitle);
    }

    private static function split(string $text): self
    {
        $split = new TrackNameParser()->splitTitle($text);

        return $split->artist === null ? new self(null, $text) : new self($split->artist, $split->title ?? $text);
    }
}
