<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Http\HlsFetcher;
use AmpedRadio\PlaylistHistory\Http\HlsFile;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\SystemClock;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Reads what is playing from an HLS stream, whose address mostly ends in ".m3u8".
 *
 * docs/sources/hls.md describes the three places where stations put the names. The playlist is read first, and the
 * sound is only downloaded when the playlist does not have them.
 */
final readonly class HlsSource implements SourceInterface
{
    public const string NAME = 'hls';

    private const int MOST_PIECES = 20;

    private UrlPolicy $policy;

    /**
     * @param string $url The address of the playlist. Never let visitors choose it.
     * @param list<string> $otherHosts Other hosts that the stream uses, such as "*.example.com" or "example.com:8000".
     * @param int $pieces How many pieces of sound to look through when the playlist has no names, from 1 to 20. Take more for a station that only names a song when it starts.
     * @param float $maxTime How many seconds one look at the stream may take in all.
     *
     * @throws InvalidArgumentException when it is not a web address or has a password in it, or a number is out of range
     */
    public function __construct(
        #[SensitiveParameter]
        private string $url,
        array $otherHosts = [],
        private int $pieces = 3,
        private HlsFetcher $fetcher = new HlsFetcher(),
        private ClockInterface $clock = new SystemClock(),
        private float $maxTime = 15.0,
    ) {
        if (! is_finite($maxTime) || $maxTime <= 0.0) {
            throw new InvalidArgumentException('maxTime must be more than 0 seconds.');
        }

        if ($pieces < 1 || $pieces > self::MOST_PIECES) {
            throw new InvalidArgumentException('The number of pieces must be from 1 to ' . self::MOST_PIECES . '.');
        }

        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);
        $this->policy = new UrlPolicy([is_string($host) ? $host . (is_int($port) ? ":{$port}" : '') : '', ...$otherHosts]);

        try {
            $this->policy->check($url);
        } catch (UrlNotAllowedException $exception) {
            throw new InvalidArgumentException("The stream needs a web address, such as \"https://stream.example.com/live.m3u8\": {$exception->getMessage()}", previous: $exception);
        }
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $deadline = microtime(true) + $this->maxTime;
        $file = $this->fetcher->fetch($this->url, $this->policy, deadline: $deadline);
        $playlist = $this->playlist($file);

        if ($playlist->smallest !== null) {
            $file = $this->fetcher->fetch($playlist->smallest, $this->policy, $file->url, $deadline);
            $playlist = $this->playlist($file);
        }

        if ($playlist->isEnded) {
            throw new UnreadableMessageException('This HLS playlist is a recording, or the stream has stopped.');
        }

        $attributes = HlsPlaylist::attributes($playlist->text);

        return new StationUpdate($station, current: match (true) {
            isset($attributes['TITLE']) => $this->fromAttributes($station, $attributes),
            $this->newestDateRange($playlist) !== null => $this->fromDateRange($station, $this->newestDateRange($playlist)),
            default => $this->fromSound($station, $playlist, $file, $deadline) ?? $this->fromText($station, $playlist->text),
        });
    }

    /**
     * @throws UnreadableMessageException
     */
    private function playlist(HlsFile $file): HlsPlaylist
    {
        if (! $file->isComplete) {
            throw new UnreadableMessageException('This HLS playlist is too large. Its newest items are at the end.');
        }

        return HlsPlaylist::parse($file->contents);
    }

    /**
     * @param array<string, string> $attributes
     */
    private function fromAttributes(string $station, array $attributes): ?PlayReport
    {
        // Stations of iHeart have more here, such as `song_spot="M" length="00:03:25"`.
        preg_match('/\bsong_spot="(\w+)"/', $attributes['URL'] ?? '', $kind);
        preg_match('/\blength="(\d\d):(\d\d):(\d\d)"/', $attributes['URL'] ?? '', $length);

        return $this->report($station, [
            'title' => $attributes['TITLE'] ?? '',
            'artist' => $attributes['ARTIST'] ?? '',
            'category' => $kind[1] ?? '',
            'duration' => $length === [] ? '' : (string) ((int) $length[1] * 3600 + (int) $length[2] * 60 + (int) $length[3]),
        ]);
    }

    /**
     * @return array<string, string>|null
     */
    private function newestDateRange(HlsPlaylist $playlist): ?array
    {
        $newest = null;
        $newestStart = null;

        foreach ($playlist->dateRanges as $range) {
            $start = SentTime::parse($range['START-DATE'] ?? null);

            // Some announce what comes next.
            if (! isset($range['X-TITLE']) || $start === null || $start > $this->clock->now() || $start < $newestStart) {
                continue;
            }

            $newest = $range;
            $newestStart = $start;
        }

        return $newest;
    }

    /**
     * @param array<string, string> $range
     */
    private function fromDateRange(string $station, array $range): ?PlayReport
    {
        return $this->report($station, [
            'title' => $range['X-TITLE'] ?? '',
            'artist' => $range['X-ARTIST'] ?? '',
            'started_at' => $range['START-DATE'] ?? '',
            'duration' => $range['DURATION'] ?? $range['PLANNED-DURATION'] ?? '',
        ]);
    }

    /**
     * @throws SourceUnavailableException when none of the pieces can be downloaded
     */
    private function fromSound(string $station, HlsPlaylist $playlist, HlsFile $file, float $deadline): ?PlayReport
    {
        if ($playlist->isEncrypted) {
            return null;
        }

        $failure = null;
        $wasRead = false;

        foreach (array_reverse(array_slice($playlist->segments, -$this->pieces)) as $segment) {
            if (($wasRead || $failure !== null) && microtime(true) >= $deadline) {
                break;
            }

            try {
                $tags = new Id3Reader()->read($this->fetcher->fetch($segment, $this->policy, $file->url, $deadline)->contents);
                $wasRead = true;
            } catch (SourceUnavailableException $exception) {
                // The oldest pieces can be gone by the time we ask for them.
                $failure = $exception;

                continue;
            }

            $newest = array_find(array_reverse($tags), static fn(array $tag): bool => isset($tag['TIT2']) || isset($tag['TIT1']));

            if ($newest !== null) {
                return $this->fromTag($station, $newest);
            }
        }

        if ($failure !== null && ! $wasRead) {
            throw $failure;
        }

        return null;
    }

    /**
     * @param array<string, string> $tag
     */
    private function fromTag(string $station, array $tag): ?PlayReport
    {
        // Triton names the station when an ad break is over.
        if (($tag['TXXX:ad_type'] ?? '') === 'endbreak') {
            return null;
        }

        $length = $tag['TLEN'] ?? '';

        return $this->report($station, [
            'title' => $tag['TIT2'] ?? $tag['TIT1'] ?? '',
            'artist' => $tag['TPE1'] ?? '',
            'album' => $tag['TALB'] ?? '',
            'label' => $tag['TPUB'] ?? '',
            'isrc' => $tag['TSRC'] ?? '',
            // Milliseconds. Less than a second is not a real length.
            'duration' => preg_match('/^\d{4,8}$/D', $length) === 1 ? (string) ((int) $length / 1000) : '',
            'type' => $tag['TXXX:cue_type'] ?? '',
            'started_at' => $tag['TXXX:cue_time_start'] ?? '',
        ]);
    }

    private function fromText(string $station, string $text): ?PlayReport
    {
        // Much software writes "no desc" here, and some has other details without a title.
        return $text === 'no desc' || HlsPlaylist::attributes($text) !== [] ? null : $this->report($station, ['title' => $text]);
    }

    /**
     * @param array<string, string> $values Empty when they are not known.
     */
    private function report(string $station, array $values): ?PlayReport
    {
        // One station sends the error page of its own server as the album.
        $values = array_filter($values, static fn(string $value): bool => stripos($value, '<html') === false);
        $values = array_filter(array_map(CleanText::from(...), $values), is_string(...));
        $title = $values['title'] ?? null;

        // Some send " - " or "***" when there is no song.
        if ($title === null || preg_match('/[\p{L}\p{N}]/u', $title) !== 1) {
            return null;
        }

        $length = $values['duration'] ?? '';
        $duration = preg_match('/^\d{1,6}(?:\.\d+)?$/D', $length) === 1 ? (float) $length : null;
        $startedAt = SentTime::parse($values['started_at'] ?? null);

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $values['artist'] ?? null,
            type: ($values['type'] ?? '') === 'ad' ? ItemType::Ad : ItemType::Unknown,
            startedAt: $startedAt,
            duration: $duration,
            album: $values['album'] ?? null,
            label: $values['label'] ?? null,
            isrc: $values['isrc'] ?? null,
            category: $values['category'] ?? null,
            payload: json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            isPast: $this->isOver($startedAt, $duration),
        );
    }

    /**
     * Some keep naming the last song until there is another.
     */
    private function isOver(?DateTimeImmutable $startedAt, ?float $duration): bool
    {
        return $startedAt !== null && $duration > 0.0 && UtcTime::add($startedAt, $duration) < $this->clock->now();
    }
}
