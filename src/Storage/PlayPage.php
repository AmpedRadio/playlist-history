<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Play\Play;

/**
 * Some of the plays that were found, newest first.
 */
final readonly class PlayPage
{
    /**
     * @param list<Play> $plays
     * @param string|null $next Pass this as `olderThan` to get the next page. Null when this is the last one.
     */
    public function __construct(
        public array $plays,
        public ?string $next = null,
    ) {}

    /**
     * @param list<Play> $plays One more than fits on the page, when there are more.
     */
    public static function from(array $plays, int $limit): self
    {
        $page = array_slice($plays, 0, $limit);

        return new self($page, count($plays) > $limit ? array_last($page)?->id : null);
    }
}
