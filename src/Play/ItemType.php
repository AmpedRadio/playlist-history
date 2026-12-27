<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

/**
 * What kind of item was played.
 *
 * Everything that airs is saved. What is not saved can never be found again, so sorting happens when it is shown.
 */
enum ItemType: string
{
    case Song = 'song';
    case Ad = 'ad';
    case Jingle = 'jingle';

    /** News, interviews and whole shows. */
    case Talk = 'talk';

    /** Many sources never say what an item is. */
    case Unknown = 'unknown';

    /** What listeners get to see, unless you ask for something else. */
    public const array PUBLIC = [self::Song, self::Unknown];
}
