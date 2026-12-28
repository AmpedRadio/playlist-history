<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Config;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayNames;

/**
 * How a station writes its titles, when that is not "Artist - Title".
 *
 * Write the text as the station does, with these words in the places of what changes:
 *
 * - `{title}` is required. Without `{artist}`, it can still be "Artist - Title", which is then split.
 * - `{artist}`
 * - `{anything}` is left out. Use it once or twice at most.
 *
 * Some examples:
 *
 *     Deep Disco - {artist} - {title}
 *     {title} | FM4 Soundpark Sessions
 *     Song*{title}*{artist}*{anything}
 *
 * All other text has to be there, though case makes no difference.
 */
final readonly class TitleFormat
{
    /** Each one makes it take far longer to find out that a long text does not fit. */
    private const int MOST_ANYTHING = 2;

    private string $pattern;

    /**
     * @throws InvalidArgumentException when a part is missing, unknown or used too often
     */
    public function __construct(string $format)
    {
        $format = CleanText::from($format) ?? '';
        preg_match_all('/\{[^{}]*\}/', $format, $found);
        $counts = array_count_values($found[0]) + ['{title}' => 0, '{artist}' => 0, '{anything}' => 0];

        $problem = match (true) {
            count($counts) > 3 => 'may only use {artist}, {title} and {anything}',
            $counts['{title}'] !== 1 => 'needs {title} once',
            $counts['{artist}'] > 1 => 'may only use {artist} once',
            $counts['{anything}'] > self::MOST_ANYTHING => 'may only use {anything} twice',
            preg_match('/\}\s*\{/', $format) === 1 => 'needs text between two parts, to know where one ends',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidArgumentException("The title format \"{$format}\" {$problem}.");
        }

        $this->pattern = '/^' . strtr(preg_quote($format, '/'), [
            '\{title\}' => '(?<title>.+?)',
            '\{artist\}' => '(?<artist>.+?)',
            '\{anything\}' => '.*?',
        ]) . '$/isuD';
    }

    /**
     * @return PlayNames|null Null when the text has another format.
     */
    public function read(string $text): ?PlayNames
    {
        if (preg_match($this->pattern, $text, $found) !== 1) {
            return null;
        }

        $title = CleanText::from($found['title'] ?? null);

        return $title === null ? null : new PlayNames(CleanText::from($found['artist'] ?? null), $title);
    }
}
