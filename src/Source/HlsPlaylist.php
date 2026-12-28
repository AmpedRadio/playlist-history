<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\TrackMetadata\Name\TextDecoder;

/**
 * A playlist of an HLS stream. It has either the same sound in several qualities, or the newest pieces of sound.
 *
 * @internal
 */
final readonly class HlsPlaylist
{
    /** In bytes. The names of a song need about a thousand. */
    private const int LONGEST_ATTRIBUTES = 20_000;

    /**
     * @param string|null $smallest The address of the playlist with the lowest quality, when this one is a list of them.
     * @param list<string> $segments The addresses of the pieces of sound, the newest last.
     * @param string $text What the newest piece says about itself.
     * @param list<array<string, string>> $dateRanges What the playlist says about a stretch of time. The names are in capitals.
     * @param bool $isEncrypted True when the pieces cannot be read without a key.
     * @param bool $isEnded True for a recording, or a stream that stopped.
     */
    private function __construct(
        public ?string $smallest,
        public array $segments,
        public string $text,
        public array $dateRanges,
        public bool $isEncrypted,
        public bool $isEnded,
    ) {}

    /**
     * @throws UnreadableMessageException when it is something else
     */
    public static function parse(string $contents): self
    {
        $lines = array_map(trim(...), explode("\n", str_replace("\r", "\n", ltrim(new TextDecoder()->decode($contents), "\u{FEFF} \t\r\n"))));

        if (! str_starts_with($lines[0], '#EXTM3U')) {
            throw new UnreadableMessageException('This address is not an HLS playlist.');
        }

        $smallest = null;
        $lowest = PHP_INT_MAX;
        $segments = [];
        $dateRanges = [];
        $text = '';
        $bandwidth = null;
        $isEncrypted = false;

        foreach ($lines as $line) {
            [$tag, $value] = [...explode(':', $line, 2), ''];

            if ($line === '') {
                continue;
            }

            if ($line[0] !== '#') {
                if ($bandwidth === null) {
                    $segments[] = $line;
                } elseif ($smallest === null || $bandwidth < $lowest) {
                    $smallest = $line;
                    $lowest = $bandwidth;
                }

                $bandwidth = null;

                continue;
            }

            match ($tag) {
                '#EXT-X-STREAM-INF' => $bandwidth = (int) (self::attributes($value)['BANDWIDTH'] ?? PHP_INT_MAX),
                '#EXTINF' => $text = trim(explode(',', $value, 2)[1] ?? ''),
                '#EXT-X-DATERANGE' => $dateRanges[] = self::attributes($value),
                '#EXT-X-KEY' => $isEncrypted = (self::attributes($value)['METHOD'] ?? '') === 'AES-128',
                default => null,
            };
        }

        return new self(
            $smallest,
            array_values(array_unique($segments)),
            $text,
            $dateRanges,
            $isEncrypted,
            in_array('#EXT-X-ENDLIST', $lines, true),
        );
    }

    /**
     * Reads `title="Smooth",artist="Santana"`.
     *
     * @return array<string, string> The names are in capitals.
     */
    public static function attributes(string $text): array
    {
        preg_match_all('/(?:^|,)\s*([\w-]++)=(?:"((?:[^"\\\\]++|\\\\.)*+)"|([^",]*+))/s', substr($text, 0, self::LONGEST_ATTRIBUTES), $matches, PREG_SET_ORDER);
        $attributes = [];

        foreach ($matches as $match) {
            $attributes[strtoupper($match[1])] = $match[3] ?? preg_replace('/\\\\(["\\\\])/', '$1', $match[2] ?? '') ?? '';
        }

        return $attributes;
    }
}
