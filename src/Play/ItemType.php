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

    /** The station talking about itself, such as for a show or contest. */
    case Promo = 'promo';

    case Jingle = 'jingle';

    /** News, interviews and whole shows. */
    case Talk = 'talk';

    /** Certainly not a song, but it is not known what it is. */
    case Other = 'other';

    /** Many sources never say what an item is. */
    case Unknown = 'unknown';

    /** What listeners get to see, unless you ask for something else. */
    public const array PUBLIC = [self::Song, self::Unknown];
}
