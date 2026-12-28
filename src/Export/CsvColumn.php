<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Export;

/**
 * What a CSV file can have. The value is the heading, unless you give your own.
 */
enum CsvColumn: string
{
    /** The station's own date. */
    case Date = 'Date';

    /** On the station's own clock. */
    case Start = 'Start';

    /** Empty while it is playing. */
    case End = 'End';

    /** How long it was really played, such as "0:04:54". */
    case Played = 'Played';

    /** How long the whole item is, when a source said so. */
    case Length = 'Length';

    case Artist = 'Artist';
    case Title = 'Title';
    case Album = 'Album';
    case Label = 'Label';
    case Isrc = 'ISRC';
    case Type = 'Type';
    case Category = 'Category';
    case Source = 'Source';

    /** The start with its date in UTC, such as "2026-12-27T12:00:00Z". An hour in autumn happens twice on the station's own clock, but not here. */
    case StartUtc = 'Start (UTC)';

    /** What the source sent, before it was split or corrected. */
    case OriginalArtist = 'Original artist';
    case OriginalTitle = 'Original title';

    case PlayId = 'Play ID';
}
