<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use Override;

/**
 * Asks Broadcast Radio what a station is playing, such as one that uses Myriad. No key is needed.
 *
 * docs/sources/broadcast-radio.md describes the message. It also has the last few items, but not how long they are.
 */
final readonly class BroadcastRadioSource implements SourceInterface
{
    public const string NAME = 'broadcast-radio';

    private const array SAVED_FIELDS = ['title', 'artist', 'artworkUrl', 'mediaItemId', 'mediaItemType', 'startDate'];

    private string $url;

    /**
     * @param int $stationId The number in the address of the station's page at broadcast.radio.
     *
     * @throws InvalidArgumentException when the ID can not be one
     */
    public function __construct(
        int $stationId,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if ($stationId < 1) {
            throw new InvalidArgumentException('A Broadcast Radio station ID is a number from 1.');
        }

        $this->url = "https://api.broadcast.radio/api/nowplaying/{$stationId}";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $data = JsonMessage::decode($this->fetcher->fetch($this->url), 'Broadcast Radio', 'body')->get('body');
        $current = $data->get('now_playing');
        $past = $data->get('recently_played')->map(fn(JsonData $item): ?PlayReport => $this->report($station, $item, isPast: true));

        // Without an item, the station's own text is shown, such as its slogan.
        return $current->get('default')->isTrue()
            ? new StationUpdate($station, past: $past, isOffAir: true, source: self::NAME)
            : new StationUpdate($station, $this->report($station, $current, isPast: false), $past);
    }

    private function report(string $station, JsonData $item, bool $isPast): ?PlayReport
    {
        $title = CleanText::from($item->get('title')->text());
        $startedAt = IsoTime::parse($item->get('startDate')->text());

        // A past item without a time has no place in the history.
        if ($title === null || ($isPast && $startedAt === null)) {
            return null;
        }

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $item->get('artist')->text(),
            startedAt: $startedAt,
            payload: $isPast ? null : JsonMessage::encode($item, self::SAVED_FIELDS),
            isPast: $isPast,
        );
    }
}
