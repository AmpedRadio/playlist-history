<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use Override;

/**
 * Asks Infomaniak what a station is playing. No key is needed.
 *
 * docs/sources/infomaniak.md describes the message. It is a list of the last 100 items, and the last is the current one.
 */
final readonly class InfomaniakSource implements SourceInterface
{
    public const string NAME = 'infomaniak';

    private string $url;

    /**
     * @param int $stationId The number after "station" in the address of the station's page in the Infomaniak Manager.
     *
     * @throws InvalidArgumentException when the ID can not be one
     */
    public function __construct(
        int $stationId,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if ($stationId < 1) {
            throw new InvalidArgumentException('An Infomaniak station ID is a number from 1.');
        }

        // The documented address sends everyone on to this one, and redirects are not followed.
        $this->url = "https://inspector.media.infomaniak.com/1/{$stationId}/metadata";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $items = JsonMessage::decode($this->fetcher->fetch($this->url), 'Infomaniak', 'data')->get('data')->items();
        $current = array_pop($items);
        $report = $current === null ? null : $this->report($station, $current, isPast: false);

        // Between two songs there can be an item without a name. Then it only matters when the last song ended.
        $items = $report === null ? array_slice($items, -1) : $items;
        $past = array_map(fn(JsonData $item): ?PlayReport => $this->report($station, $item, isPast: true), $items);

        return new StationUpdate($station, $report, array_values(array_filter($past)));
    }

    private function report(string $station, JsonData $item, bool $isPast): ?PlayReport
    {
        $title = CleanText::from($item->get('title')->text());
        $startedAt = SentTime::parse($item->get('date')->text());

        if ($title === null || trim($title, '- ') === '' || ($isPast && $startedAt === null)) {
            return null;
        }

        // This is how long it was on air, and not the length of the song.
        $seconds = $isPast ? $item->get('duration')->number() : null;

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            startedAt: $startedAt,
            endedAt: $startedAt === null || $seconds === null || $seconds <= 0.0 || $seconds > 86_400.0 ? null : UtcTime::add($startedAt, $seconds),
            payload: $isPast ? null : JsonMessage::encode($item, ['title', 'date', 'microtime']),
            isPast: $isPast,
        );
    }
}
