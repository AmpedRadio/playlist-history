<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use Override;

/**
 * Asks CloudRadio what a station is playing. No key is needed.
 *
 * docs/sources/cloudradio.md describes the message. CloudRadio gives the artist and title as one text, and does not
 * say how long an item is or when earlier ones were played.
 */
final readonly class CloudRadioSource implements SourceInterface
{
    public const string NAME = 'cloudradio';

    private string $url;

    /**
     * @param string $stationId The station's ID in the addresses on its "Widgets & Links" page, such as "f6844eec".
     *
     * @throws InvalidArgumentException when the ID can not be one
     */
    public function __construct(
        string $stationId,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if (preg_match('/^[a-z0-9_-]{1,100}$/iD', $stationId) !== 1) {
            throw new InvalidArgumentException('A CloudRadio station ID only has letters, digits, "_" and "-", such as "f6844eec".');
        }

        $this->url = "https://public.cloudrad.io/{$stationId}/status";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $message = $this->fetcher->fetch($this->url);
        $data = JsonMessage::decode($message, 'CloudRadio', 'status');

        if ($data->get('status')->text() === 'offline') {
            return new StationUpdate($station, isOffAir: true, source: self::NAME);
        }

        $text = CleanText::from($data->get('current_track', 'title')->text());

        if ($text === null || trim($text, '- ') === '') {
            return new StationUpdate($station);
        }

        [$artist, $title] = $this->names($text, CleanText::from($data->get('history', 0, 'title')->text()));

        return new StationUpdate($station, current: new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $artist,
            startedAt: IsoTime::parse($data->get('current_track', 'start_time')->text()),
            payload: $message,
        ));
    }

    /**
     * The current item is "Title - Artist", but the history starts with the same item as "Artist - Title". Comparing
     * them shows where to split a text with more than one " - ".
     *
     * @return array{string|null, string} The artist and the title.
     */
    private function names(string $text, ?string $newest): array
    {
        if ($text === $newest) {
            return [null, $text];
        }

        $parts = explode(' - ', $text);

        for ($count = count($parts) - 1; $count > 0; $count--) {
            $title = implode(' - ', array_slice($parts, 0, $count));
            $artist = implode(' - ', array_slice($parts, $count));

            if ("{$artist} - {$title}" === $newest) {
                return [$artist, $title];
            }
        }

        // More titles than artists have a " - " in them, such as "Smooth - Live".
        $artist = count($parts) > 1 ? array_pop($parts) : null;

        return [$artist, implode(' - ', $parts)];
    }
}
