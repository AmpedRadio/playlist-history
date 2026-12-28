<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongStatus;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\ServiceLink;

/**
 * A play together with what the song library knows about its song, ready to show.
 *
 * For the names, a correction of the play comes first, then the library, and then what the source sent.
 */
final readonly class PlayDetails
{
    public ?string $artist;

    public string $title;

    public ?string $album;

    public ?string $label;

    public ?string $isrc;

    /** @var list<ServiceLink> One per music service. */
    public array $links;

    /** @var list<ArtworkLink> The suggested one is first. */
    public array $artwork;

    /** @var list<ArtistImage> */
    public array $artistImages;

    /**
     * @param Song|null $song Null when the play has no song, or there is no library.
     */
    public function __construct(
        public Play $play,
        public ?Song $song = null,
    ) {
        // Until it is found, the library only has the names from the first report.
        $isKnown = $song !== null && ($song->status === SongStatus::Found || $song->correctedFields !== []);
        $isCorrected = $play->correctedAt !== null;
        $this->artist = $isKnown && ! $isCorrected ? $song->artist : $play->artist;
        $this->title = $isKnown && ! $isCorrected ? $song->title : $play->title;
        $this->album = $this->best($song, 'album', $song?->album, $play->album);
        $this->label = $this->best($song, 'label', $song?->label, $play->label);
        $this->isrc = $this->best($song, 'isrc', $song?->isrc, $play->isrc);
        $this->links = $song->links ?? [];
        $this->artwork = $song->artwork ?? [];
        $this->artistImages = $song->artistImages ?? [];
    }

    private function best(?Song $song, string $field, ?string $fromSong, ?string $fromPlay): ?string
    {
        if ($this->play->correctedAt !== null) {
            return $fromPlay ?? $fromSong;
        }

        // A person may have emptied it in the library on purpose.
        return $song?->isCorrected($field) === true ? $fromSong : $fromSong ?? $fromPlay;
    }
}
