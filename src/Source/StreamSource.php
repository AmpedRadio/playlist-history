<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\StreamInfoFetcher;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use AmpedRadio\TrackMetadata\Name\TextDecoder;
use Override;
use SensitiveParameter;

/**
 * Listens to a stream for a moment, to read what is playing.
 *
 * docs/sources/stream.md describes the message. This needs nothing but the address that listeners use, so it works when
 * the status page of an Icecast or SHOUTcast server is hidden. Use IcecastSource or ShoutcastSource when it is not.
 */
final readonly class StreamSource implements SourceInterface
{
    public const string NAME = 'stream';

    private UrlPolicy $policy;

    /**
     * @param string $url The address of the sound itself, not of a playlist. Never let visitors choose it.
     * @param list<string> $otherHosts Other hosts that the stream may send us to, such as "*.example.com" or "example.com:8000".
     *
     * @throws InvalidArgumentException when it is not a web address, or has a password in it
     */
    public function __construct(
        #[SensitiveParameter]
        private string $url,
        array $otherHosts = [],
        private StreamInfoFetcher $fetcher = new StreamInfoFetcher(),
    ) {
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);
        $this->policy = new UrlPolicy([is_string($host) ? $host . (is_int($port) ? ":{$port}" : '') : '', ...$otherHosts]);

        try {
            $this->policy->check($url);
        } catch (UrlNotAllowedException $exception) {
            throw new InvalidArgumentException("The stream needs a web address, such as \"https://stream.example.com/live\": {$exception->getMessage()}", previous: $exception);
        }
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $text = new TextDecoder()->decode($this->fetcher->fetch($this->url, $this->policy));
        $values = array_filter([
            'StreamTitle' => $this->value('StreamTitle', $text),
            'StreamUrl' => $this->value('StreamUrl', $text),
            'adw_ad' => $this->value('adw_ad', $text),
        ], is_string(...));
        $title = CleanText::from($values['StreamTitle'] ?? null);

        // Some send " - " or "***" when there is no song.
        if ($title === null || preg_match('/[\p{L}\p{N}]/u', $title) !== 1) {
            return new StationUpdate($station);
        }

        // Mostly a web address or empty, but some software puts "&artist=Santana&title=Smooth&album=Supernatural" here.
        $link = $values['StreamUrl'] ?? '';
        $details = preg_match('/^&?\w+=/', $link) === 1 ? FormFields::parse(ltrim($link, '&')) : [];
        $hasNames = CleanText::from($details['artist'] ?? null) !== null && CleanText::from($details['title'] ?? null) !== null;

        return new StationUpdate($station, current: new PlayReport(
            station: $station,
            source: self::NAME,
            title: $hasNames ? $details['title'] : $title,
            artist: $hasNames ? $details['artist'] : null,
            // Ads that were put in for this one listener.
            type: ($values['adw_ad'] ?? '') === 'true' ? ItemType::Ad : ItemType::Unknown,
            duration: $this->duration($details['duration'] ?? ''),
            album: $details['album'] ?? null,
            payload: json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ));
    }

    /**
     * Some send seconds and others milliseconds. No song takes 10,000 seconds, or less than 10.
     */
    private function duration(string $duration): ?float
    {
        if (preg_match('/^\d{1,8}$/D', $duration) !== 1) {
            return null;
        }

        return (int) $duration < 10_000 ? (float) $duration : (int) $duration / 1000;
    }

    /**
     * Quotes are not escaped, so "It's Me" can only be told apart by what comes after the last one.
     */
    private function value(string $name, string $text): ?string
    {
        return preg_match("/(?:^|;)\\s*{$name}='(.*?)'(?:;\\s*\\w+=|;?\\s*$)/s", $text, $match) === 1 ? $match[1] : null;
    }
}
