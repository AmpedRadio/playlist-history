<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

/**
 * Reads named values from the end of a web address, or from a form that was sent.
 *
 * PHP can do this too, but playout software does not always write an address correctly. An "&" in a name should be
 * sent as "%26". When it is not, the text after it is put back where it belongs.
 *
 * @internal
 */
final readonly class FormFields
{
    private const int MOST_FIELDS = 100;

    /**
     * @return array<string> By name.
     */
    public static function parse(string $text): array
    {
        $parts = [];

        foreach (explode('&', ltrim($text, '?'), self::MOST_FIELDS) as $part) {
            $last = array_key_last($parts);

            if ($last !== null && preg_match('/^[\w.\-\[\]%]+=/', $part) !== 1) {
                $parts[$last] .= "%26{$part}";
            } else {
                $parts[] = $part;
            }
        }

        $fields = [];

        foreach ($parts as $part) {
            [$name, $value] = [...explode('=', $part, 2), ''];
            $fields[urldecode($name)] = urldecode($value);
        }

        return $fields;
    }
}
