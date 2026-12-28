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
 * Asks laut.fm what a station is playing. No key is needed.
 *
 * docs/sources/laut-fm.md describes the message. It is a list of the last 10 items, and the first is the current one.
 */
final readonly class LautFmSource implements SourceInterface
{
    public const string NAME = 'laut.fm';

    private const array SAVED_FIELDS = ['id', 'type', 'title', 'album', 'length', 'genre', 'releaseyear', 'started_at', 'ends_at', 'live'];

    private string $url;

    /**
     * @param string $name The station's name in its address, such as "eins" for https://laut.fm/eins.
     *
     * @throws InvalidArgumentException when the name can not be one
     */
    public function __construct(
        string $name,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if (preg_match('/^[a-z0-9_-]{1,100}$/iD', $name) !== 1) {
            throw new InvalidArgumentException('A laut.fm station name only has letters, digits, "_" and "-", such as "eins".');
        }

        $this->url = "https://api.laut.fm/station/{$name}/last_songs";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $items = JsonMessage::decodeList($this->fetcher->fetch($this->url), 'laut.fm')->items();
        $current = array_shift($items);
        $past = array_map(fn(JsonData $item): ?PlayReport => $this->report($station, $item, isPast: true), $items);

        return new StationUpdate(
            $station,
            current: $current === null ? null : $this->report($station, $current, isPast: false),
            past: array_values(array_filter($past)),
        );
    }

    private function report(string $station, JsonData $item, bool $isPast): ?PlayReport
    {
        // Live shows send slogans too, with an empty title.
        $title = CleanText::from($item->get('title')->text());
        $startedAt = SentTime::parse($item->get('started_at')->text());

        if ($title === null || ($isPast && $startedAt === null)) {
            return null;
        }

        // In a live show, everything has the same ID and is called a song.
        $isLive = $item->get('live')->isTrue();

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $item->get('artist', 'name')->text(),
            startedAt: $startedAt,
            // Until the next item starts, this is a plan, or a minute after the start in a live show.
            endedAt: $isPast ? SentTime::parse($item->get('ends_at')->text()) : null,
            duration: $item->get('length')->number(),
            album: $item->get('album')->text(),
            category: $isLive ? null : $item->get('type')->text(),
            sourceTrackId: $isLive ? null : $item->get('id')->text(),
            payload: $isPast ? null : JsonMessage::encode($item, self::SAVED_FIELDS, ['artist' => $item->get('artist', 'name')->text()]),
            isPast: $isPast,
        );
    }
}
