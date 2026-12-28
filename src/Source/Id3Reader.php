<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\TrackMetadata\Name\TextDecoder;

/**
 * Finds the ID3 tags inside a piece of sound from an HLS stream.
 *
 * They are the same as those in an MP3 file. HLS allows three kinds of files: only sound, MPEG transport streams and MP4.
 *
 * @internal
 */
final readonly class Id3Reader
{
    private const int PACKET = 188;

    private const int HEADER = 10;

    /** In bytes. */
    private const int LONGEST_TEXT = 10_000;

    /** Pictures can be large, but this is only about names. */
    private const int LARGEST_TAG = 1_000_000;

    /**
     * @return list<array<string, string>> The texts in each tag by their ID3 name, such as "TIT2", the newest last. "TXXX:cue_type" is one that ID3 has no name for.
     */
    public function read(string $sound): array
    {
        $isTransportStream = ($sound[0] ?? '') === 'G' && ($sound[self::PACKET] ?? 'G') === 'G';
        $tags = [];

        foreach ($isTransportStream ? $this->channels($sound) : [$sound] as $bytes) {
            $at = strpos($bytes, 'ID3');

            while ($at !== false) {
                // Going on after the tag keeps one from being read again as part of another.
                [$texts, $end] = $this->tag($bytes, $at);
                $at = strpos($bytes, 'ID3', $end);

                if ($texts !== []) {
                    $tags[] = $texts;
                }
            }
        }

        return $tags;
    }

    /**
     * A transport stream cuts everything into packets of 188 bytes, and mixes those of the sound and the tags.
     *
     * @return array<int, string>
     */
    private function channels(string $sound): array
    {
        $channels = [];

        for ($at = 0; $at + self::PACKET <= strlen($sound); $at += self::PACKET) {
            $flags = ord($sound[$at + 3]);
            // Some packets start with extra bytes that say how many there are.
            $start = 4 + (($flags & 0x20) === 0 ? 0 : 1 + ord($sound[$at + 4]));

            if ($sound[$at] === 'G' && ($flags & 0x10) !== 0 && $start < self::PACKET) {
                $channel = (ord($sound[$at + 1]) & 0x1F) << 8 | ord($sound[$at + 2]);
                $channels[$channel] = ($channels[$channel] ?? '') . substr($sound, $at + $start, self::PACKET - $start);
            }
        }

        return $channels;
    }

    /**
     * @return array{array<string, string>, int} The texts, and where the tag ends. No texts when these bytes only look like a tag.
     */
    private function tag(string $bytes, int $at): array
    {
        $header = substr($bytes, $at, self::HEADER);

        // Version 2.3 or 2.4, without the rare options that change how the rest is read.
        if (preg_match('/^ID3([\x03\x04])\x00[\x00-\x3F]([\x00-\x7F]{4})$/Ds', $header, $match) !== 1) {
            return [[], $at + 3];
        }

        $size = $this->sevenBits($match[2]);
        $end = min($at + self::HEADER + min($size, self::LARGEST_TAG), strlen($bytes));
        $texts = [];

        for ($at += self::HEADER; $at + self::HEADER <= $end; $at += self::HEADER + $length) {
            $name = substr($bytes, $at, 4);
            $sizeBytes = substr($bytes, $at + 4, 4);

            if (preg_match('/^[A-Z][A-Z0-9]{3}$/D', $name) !== 1) {
                break;
            }

            // Some software writes the length in 2.4 the way that 2.3 did.
            $length = $match[1] === "\x04" && preg_match('/^[\x00-\x7F]{4}$/Ds', $sizeBytes) === 1
                ? $this->sevenBits($sizeBytes)
                : ord($sizeBytes[0]) << 24 | ord($sizeBytes[1]) << 16 | ord($sizeBytes[2]) << 8 | ord($sizeBytes[3]);

            if ($length === 0 || $at + self::HEADER + $length > $end) {
                break;
            }

            if ($name[0] === 'T' && $length <= self::LONGEST_TEXT) {
                $parts = $this->texts(substr($bytes, $at + self::HEADER, $length));

                if ($name === 'TXXX') {
                    $name .= ':' . array_shift($parts);
                }

                $texts[$name] ??= implode(', ', array_filter($parts, static fn(string $part): bool => $part !== ''));
            }
        }

        return [$texts, min($at, strlen($bytes))];
    }

    /**
     * @return non-empty-list<string>
     */
    private function texts(string $bytes): array
    {
        $text = substr($bytes, 1);
        $text = match ($bytes[0]) {
            // Starts with two bytes that say in which order the others are.
            "\x01" => mb_convert_encoding($text, 'UTF-8', str_starts_with($text, "\xFE\xFF") ? 'UTF-16BE' : 'UTF-16LE'),
            "\x02" => mb_convert_encoding($text, 'UTF-8', 'UTF-16BE'),
            default => new TextDecoder()->decode($text),
        };

        return explode("\0", str_replace("\u{FEFF}", '', $text));
    }

    /**
     * ID3 leaves the first bit of each byte empty, so that a length never looks like sound.
     */
    private function sevenBits(string $bytes): int
    {
        return ord($bytes[0]) << 21 | ord($bytes[1]) << 14 | ord($bytes[2]) << 7 | ord($bytes[3]);
    }
}
