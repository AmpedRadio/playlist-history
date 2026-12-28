<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use DateTimeImmutable;
use Override;

/**
 * Always gives the same two songs, one of them with HTML in its name.
 */
final readonly class ExampleSource implements SourceInterface
{
    #[Override]
    public function latest(string $station): StationUpdate
    {
        return new StationUpdate(
            $station,
            new PlayReport($station, 'example', 'Smooth', artist: 'Tom & <b>Jerry</b>', album: 'Supernatural', sourcePlayId: '2'),
            [new PlayReport($station, 'example', 'Thank You', artist: 'Dido', startedAt: new DateTimeImmutable('-5 minutes'), sourcePlayId: '1', isPast: true)],
        );
    }
}
