<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use AmpedRadio\SongLibrary\Lookup\SongFinderInterface;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Override;

/**
 * Finds every song, with its names in capitals.
 */
final class FakeFinder implements SongFinderInterface
{
    public int $lookups = 0;

    #[Override]
    public function find(Song $song): LookupResult
    {
        $this->lookups++;
        $track = new TrackProfiler()->fromText(mb_strtoupper($song->artistToLookUp()), mb_strtoupper($song->titleToLookUp()), album: 'Found Album');

        return new LookupResult(
            track: $track,
            original: $track,
            country: 'US',
            confidence: 1.0,
            links: [new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'test')],
            artwork: [new ArtworkLink('https://example.com/1.jpg', 600, 'test')],
        );
    }
}
