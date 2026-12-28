<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Http\ServerAddress;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use DateTimeImmutable;
use DateTimeZone;
use Override;

/**
 * Asks a LibreTime or Airtime server what a station plays.
 *
 * docs/sources/libretime.md describes the message.
 */
final readonly class LibreTimeSource implements SourceInterface
{
    public const string NAME = 'libretime';

    /** The message also has the names of files and who added them. */
    private const array SAVED_FIELDS = ['id', 'track_title', 'artist_name', 'album_title', 'label', 'isrc_number', 'genre', 'year', 'length', 'track_type_id'];

    private string $url;

    /**
     * @param string $server The address of the server, such as "https://wxyz.airtime.pro".
     *
     * @throws InvalidArgumentException when it is not a web address, or has a password in it
     */
    public function __construct(
        string $server,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        $this->url = ServerAddress::from($server) . '/api/live-info-v2?timezone=UTC&days=1&shows=1';
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $data = JsonMessage::decode($this->fetcher->fetch($this->url), 'LibreTime', 'tracks');
        // Without this, times that are not in UTC would be hours off.
        $timeZone = strtoupper($data->get('station', 'timezone')->text() ?? '') === 'UTC' ? new DateTimeZone('UTC') : null;
        $current = $this->report($station, $data->get('tracks', 'current'), $timeZone, isPast: false);
        $previous = $this->report($station, $data->get('tracks', 'previous'), $timeZone, isPast: true, nextStart: $current?->startedAt);

        return new StationUpdate($station, $current, past: $previous === null ? [] : [$previous]);
    }

    private function report(string $station, JsonData $item, ?DateTimeZone $timeZone, bool $isPast, ?DateTimeImmutable $nextStart = null): ?PlayReport
    {
        $details = $item->get('metadata');
        $title = $this->text($details->get('track_title'));
        // Without a title, there is only one text such as "Santana - Smooth", or " - Smooth" without an artist.
        $title ??= CleanText::from(preg_replace('/^\s*-\s|\s-\s*$/', '', $this->text($item->get('name')) ?? ''));
        $startedAt = SentTime::parse($item->get('starts')->text(), $timeZone);
        $endsAt = SentTime::parse($item->get('ends')->text(), $timeZone);

        if ($title === null || trim($title, '- ') === '' || ($isPast && $startedAt === null)) {
            return null;
        }

        // These are planned ends. An item was cut short when the next one started before it, or can still be.
        $isEndKnown = $isPast && ($nextStart === null || $endsAt <= $nextStart);

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $this->text($details->get('artist_name')),
            startedAt: $startedAt,
            endedAt: $isEndKnown ? $endsAt : null,
            duration: $startedAt === null || $endsAt === null ? null : max(0.0, UtcTime::between($startedAt, $endsAt)),
            album: $this->text($details->get('album_title')),
            label: $this->text($details->get('label')),
            isrc: $this->text($details->get('isrc_number')),
            category: $details->get('track_type_id')->text() ?? $this->text($item->get('type')),
            sourceTrackId: $details->get('id')->text(),
            payload: $isPast ? null : $this->payload($item),
            isPast: $isPast,
        );
    }

    /**
     * Every text is sent as HTML, such as "Simon &amp; Garfunkel".
     */
    private function text(JsonData $value): ?string
    {
        return CleanText::from(html_entity_decode($value->text() ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function payload(JsonData $item): string
    {
        $fields = [];

        foreach (['starts', 'ends', 'type', 'name'] as $name) {
            $fields[$name] = $item->get($name)->text();
        }

        foreach (self::SAVED_FIELDS as $name) {
            $fields['metadata'][$name] = $item->get('metadata', $name)->text();
        }

        return json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
