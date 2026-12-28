<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Receiver\HistorySourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\SystemClock;
use Dom\Element;
use Override;
use Psr\Clock\ClockInterface;

/**
 * Asks Triton Digital what a station plays. Many large stations stream through Triton.
 *
 * docs/sources/triton.md describes the messages.
 */
final readonly class TritonSource implements HistorySourceInterface
{
    public const string NAME = 'triton';

    /** The most that Triton gives. */
    private const int HISTORY_ITEMS = 50;

    private string $url;

    /**
     * @param string $mountName The stream's name at Triton, such as "WXYZFMAAC". It is in the address of the stream.
     *
     * @throws InvalidArgumentException when the name can not be one
     */
    public function __construct(
        string $mountName,
        private MessageFetcher $fetcher = new MessageFetcher(),
        private ClockInterface $clock = new SystemClock(),
    ) {
        if (preg_match('/^[A-Z0-9_-]{1,100}$/D', $mountName) !== 1) {
            throw new InvalidArgumentException('A Triton mount name only has capital letters, digits, "_" and "-", such as "WXYZFMAAC".');
        }

        $this->url = "https://np.tritondigital.com/public/nowplaying?mountName={$mountName}&numberToFetch=";
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        // The newest item can be one without a name, so ask for a few.
        return new StationUpdate($station, current: $this->reports($station, 3, isPast: false)[0] ?? null);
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
        $root = XmlMessage::decode(XmlMessage::text($this->fetcher->fetch($this->url . $count)), 'Triton', ['nowplaying-info-list']);
        $reports = [];

        foreach ($root->getElementsByTagName('nowplaying-info') as $item) {
            $report = $this->report($station, $item, $isPast);

            if ($report !== null) {
                $reports[] = $report;
            }
        }

        return $reports;
    }

    private function report(string $station, Element $item, bool $isPast): ?PlayReport
    {
        $values = [];

        foreach ($item->getElementsByTagName('property') as $property) {
            $value = CleanText::from($property->textContent);

            // Some stations send the name of a field that was never filled in, such as "{isrc}".
            if ($value !== null && preg_match('/^\{\w+\}$/D', $value) !== 1) {
                $values[$property->getAttribute('name') ?? ''] = $value;
            }
        }

        $title = $values['cue_title'] ?? null;
        $startedAt = SentTime::parse($values['cue_time_start'] ?? null);

        if ($title === null || $startedAt === null || strtolower($title) === 'endbreak') {
            return null;
        }

        $duration = $this->duration($values['cue_time_duration'] ?? '');
        // Triton keeps showing the last item until there is another, also when it is long over.
        $isOver = $duration !== null && UtcTime::add($startedAt, $duration) < $this->clock->now();

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $values['track_artist_name'] ?? null,
            type: match ($item->getAttribute('type')) {
                'ad' => ItemType::Ad,
                'speech' => ItemType::Talk,
                // Stations also use "track" for their own jingles.
                default => ItemType::Unknown,
            },
            startedAt: $startedAt,
            duration: $duration,
            album: $values['track_album_name'] ?? null,
            label: $values['track_album_publisher'] ?? null,
            isrc: $values['track_isrc'] ?? null,
            sourceTrackId: $values['track_id'] ?? null,
            payload: $isPast ? null : json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            isPast: $isPast || $isOver,
        );
    }

    /**
     * Mostly milliseconds, but some stations send seconds such as "253.5", or "4:13" or "00:04:13".
     */
    private function duration(string $duration): ?float
    {
        return match (true) {
            preg_match('/^(?:(\d{1,2}):)?(\d{1,2}):(\d\d)$/D', $duration, $match) === 1 => (float) ((int) $match[1] * 3600 + (int) $match[2] * 60 + (int) $match[3]),
            preg_match('/^\d{1,5}\.\d+$/D', $duration) === 1 => (float) $duration,
            // Less than a second is not a real length. One station sends 300 for every song.
            preg_match('/^\d{4,8}$/D', $duration) === 1 => (int) $duration / 1000,
            default => null,
        };
    }
}
