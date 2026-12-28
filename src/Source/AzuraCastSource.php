<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use Override;

/**
 * Asks an AzuraCast server what a station is playing, for when its web hook cannot be used.
 */
final readonly class AzuraCastSource implements SourceInterface
{
    private string $url;

    /**
     * @param string $server The address of the server, such as "https://radio.example.com". Never let visitors choose it.
     * @param string $stationName The station's short name or number in AzuraCast.
     *
     * @throws InvalidArgumentException when the address is not a web address, or the name is empty
     */
    public function __construct(
        string $server,
        string $stationName,
        private MessageFetcher $fetcher = new MessageFetcher(),
        private AzuraCastReader $reader = new AzuraCastReader(),
    ) {
        if (preg_match('/^https?:\/\/[^\s?#@]+$/iD', $server) !== 1) {
            throw new InvalidArgumentException('The server must be a web address, such as "https://radio.example.com".');
        }

        if (trim($stationName) === '') {
            throw new InvalidArgumentException('The station name is empty.');
        }

        $this->url = rtrim($server, '/') . '/api/nowplaying/' . rawurlencode($stationName);
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        return $this->reader->read($station, $this->fetcher->fetch($this->url));
    }
}
