<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

/**
 * Makes ID3 tags for tests.
 */
final readonly class Id3
{
    /**
     * @param array<string, string> ...$frames What is in each frame, by name. Take another array for a name that is used twice.
     */
    public static function tag(array ...$frames): string
    {
        $body = '';

        foreach ($frames as $group) {
            foreach ($group as $name => $contents) {
                $body .= $name . self::size(strlen($contents)) . "\0\0" . $contents;
            }
        }

        return "ID3\4\0\0" . self::size(strlen($body)) . $body;
    }

    private static function size(int $size): string
    {
        return chr($size >> 21 & 0x7F) . chr($size >> 14 & 0x7F) . chr($size >> 7 & 0x7F) . chr($size & 0x7F);
    }
}
