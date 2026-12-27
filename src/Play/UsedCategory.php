<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

/**
 * A category that a station's sources have sent.
 */
final readonly class UsedCategory
{
    /**
     * @param string $category As the source wrote it.
     * @param int $plays How many plays had it.
     * @param ItemType $type What your rules make of it. Unknown when there is no rule for it yet.
     */
    public function __construct(
        public string $category,
        public int $plays,
        public ItemType $type,
    ) {}
}
