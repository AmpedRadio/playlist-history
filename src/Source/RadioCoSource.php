<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\HistorySourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use Override;

/**
 * Asks Radio.co what a station is playing. No key is needed.
 *
 * docs/sources/radio-co.md describes the messages. Radio.co gives the artist and title as one text, and does not
 * say how long an item is or what kind of item it is.
 */
final readonly class RadioCoSource implements HistorySourceInterface
{
    public const string NAME = 'radio.co';

    private string $url;

    /**
     * @param string $stationId The station's ID at Radio.co, such as "s7ee52dd88". It is in the address of its stream.
     *
     * @throws InvalidArgumentException when the ID can not be one
     */
    public function __construct(
        string $stationId,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if (preg_match('/^[a-z0-9]{1,50}$/iD', $stationId) !== 1) {
            throw new InvalidArgumentException('A Radio.co station ID only has letters and digits, such as "s7ee52dd88".');
        }

        $this->url = "https://public.radio.co/stations/{$stationId}";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $message = $this->fetcher->fetch("{$this->url}/status");
        $data = JsonMessage::decode($message, 'Radio.co', 'status');

        return $data->get('status')->text() === 'offline'
            ? new StationUpdate($station, isOffAir: true, source: self::NAME)
            : new StationUpdate($station, current: $this->report($station, $data->get('current_track'), $message));
    }

    #[Override]
    public function history(string $station): array
    {
        $data = JsonMessage::decode($this->fetcher->fetch("{$this->url}/history"), 'Radio.co', 'tracks');

        return $data->get('tracks')->map(fn(JsonData $item): ?PlayReport => $this->report($station, $item));
    }

    /**
     * @param string|null $message Only for the current item.
     */
    private function report(string $station, JsonData $item, ?string $message = null): ?PlayReport
    {
        $title = CleanText::from($item->get('title')->text());
        $startedAt = IsoTime::parse($item->get('start_time')->text());

        // A past item without a time has no place in the history.
        if ($title === null || trim($title, '- ') === '' || ($message === null && $startedAt === null)) {
            return null;
        }

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            startedAt: $startedAt,
            payload: $message,
            isPast: $message === null,
        );
    }
}
