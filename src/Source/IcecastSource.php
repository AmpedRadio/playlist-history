<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Http\ServerAddress;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use Override;

/**
 * Asks an Icecast server what one of its streams is playing.
 *
 * docs/sources/icecast.md describes the message. Icecast only knows a text, usually "Artist - Title". It is off air
 * when the server does not have the stream, which is also what a wrong mount point looks like.
 */
final readonly class IcecastSource implements SourceInterface
{
    public const string NAME = 'icecast';

    /** The server says more, such as who is listening. That does not belong in the history. */
    private const array SAVED_FIELDS = ['listenurl', 'server_name', 'server_type', 'artist', 'title', 'display-title', 'yp_currently_playing'];

    private string $url;

    private string $mount;

    /**
     * @param string $server The address of the server, such as "https://stream.example.com:8443". Never let visitors choose it.
     * @param string $mount The stream's mount point, such as "/live.mp3".
     *
     * @throws InvalidArgumentException when the address is not a web address, or the mount point is empty
     */
    public function __construct(
        string $server,
        string $mount,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        $this->mount = $this->plainMount($mount);

        if ($this->mount === '') {
            throw new InvalidArgumentException('The mount point is empty.');
        }

        // Asking for only one mount point makes some servers list the addresses of its listeners.
        $this->url = ServerAddress::from($server) . '/status-json.xsl';
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $source = JsonMessage::decode($this->fetcher->fetch($this->url), 'Icecast', 'icestats')->get('icestats', 'source');

        // One stream is sent by itself, and more as a list.
        foreach ([$source, ...$source->items()] as $stream) {
            if ($this->mountOf($stream) === $this->mount) {
                return new StationUpdate($station, current: $this->report($station, $stream));
            }
        }

        return new StationUpdate($station, isOffAir: true, source: self::NAME);
    }

    private function report(string $station, JsonData $stream): ?PlayReport
    {
        $artist = CleanText::from($stream->get('artist')->text());
        $title = CleanText::from($stream->get('title')->text()) ?? CleanText::from($stream->get('display-title')->text());

        if ($title === null || trim($title, '- ') === '') {
            return null;
        }

        $fields = array_map(static fn(string $field): ?string => $stream->get($field)->text(), self::SAVED_FIELDS);

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            // Some encoders send the artist, and then again in the title.
            artist: $artist !== null && str_starts_with($title, "{$artist} - ") ? null : $artist,
            payload: json_encode(
                array_filter(array_combine(self::SAVED_FIELDS, $fields), is_string(...)),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ),
        );
    }

    private function mountOf(JsonData $stream): string
    {
        $path = parse_url($stream->get('listenurl')->text() ?? '', PHP_URL_PATH);

        return $this->plainMount($stream->get('mount')->text() ?? (is_string($path) ? $path : ''));
    }

    private function plainMount(string $mount): string
    {
        return trim(rawurldecode($mount), "/ \t\r\n");
    }
}
