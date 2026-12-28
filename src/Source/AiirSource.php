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
 * Asks Aiir what a stream is playing. No key is needed.
 *
 * docs/sources/aiir.md describes the message. Aiir does not say how long an item is or what kind of item it is.
 */
final readonly class AiirSource implements HistorySourceInterface
{
    public const string NAME = 'aiir';

    private const int HISTORY_ITEMS = 100;

    private string $url;

    /**
     * @param string $mountpoint The 13 letters and digits in the address of the stream, such as "abcdefghijkvv".
     *
     * @throws InvalidArgumentException when the mountpoint can not be one
     */
    public function __construct(
        string $mountpoint,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if (preg_match('/^[a-z0-9]{1,50}$/iD', $mountpoint) !== 1) {
            throw new InvalidArgumentException('An Aiir mountpoint only has letters and digits, such as "abcdefghijkvv".');
        }

        $this->url = "https://streaming-api.aiir.com/mounts/metadata/history/{$mountpoint}?limit=";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        return new StationUpdate($station, current: $this->reports($station, 1, isPast: false)[0] ?? null);
    }

    #[Override]
    public function history(string $station): array
    {
        return $this->reports($station, self::HISTORY_ITEMS, isPast: true);
    }

    /**
     * @return list<PlayReport> The newest first.
     */
    private function reports(string $station, int $count, bool $isPast): array
    {
        return JsonMessage::decodeList($this->fetcher->fetch($this->url . $count), 'Aiir')
            ->map(fn(JsonData $item): ?PlayReport => $this->report($station, $item, $isPast));
    }

    private function report(string $station, JsonData $item, bool $isPast): ?PlayReport
    {
        $title = CleanText::from($item->get('title')->text());
        $startedAt = SentTime::parse($item->get('timestamp')->text());

        if ($title === null || trim($title, '- ') === '' || ($isPast && $startedAt === null)) {
            return null;
        }

        $artist = CleanText::from($item->get('artist')->text());

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $artist === null ? $title : $this->withoutArtist($title, $artist),
            artist: $artist,
            startedAt: $startedAt,
            payload: $isPast ? null : JsonMessage::encode($item, ['title', 'artist', 'timestamp']),
            isPast: $isPast,
        );
    }

    /**
     * Also when the artist is sent by itself, the title still has it, before or after the real title.
     */
    private function withoutArtist(string $title, string $artist): string
    {
        return match (true) {
            str_starts_with($title, "{$artist} - ") => substr($title, strlen("{$artist} - ")),
            str_ends_with($title, " - {$artist}") => substr($title, 0, -strlen(" - {$artist}")),
            default => $title,
        };
    }
}
