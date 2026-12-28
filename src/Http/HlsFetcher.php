<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use SensitiveParameter;
use Uri\Rfc3986\Uri;

/**
 * Downloads the playlists and pieces of sound that an HLS stream is made of.
 *
 * A playlist can name any address, so it is only followed to hosts that you list.
 */
final readonly class HlsFetcher
{
    private const int MOST_BYTES = 2_000_000;

    private UrlOpener $opener;

    /**
     * @param ClientInterface|null $client Your own needs a limit for time and size, and may not follow redirects.
     * @param string $userAgent Name your app, so that a station can tell who is listening.
     * @param float $maxTime About how many seconds one file may take. One look at a stream mostly needs one to five files.
     *
     * @throws InvalidArgumentException when the time makes no sense
     */
    public function __construct(
        ?ClientInterface $client = null,
        string $userAgent = 'playlist-history',
        private float $maxTime = 5.0,
    ) {
        if (! is_finite($maxTime) || $maxTime <= 0.0) {
            throw new InvalidArgumentException('maxTime must be more than 0 seconds.');
        }

        $this->opener = new UrlOpener($client, $userAgent);
    }

    /**
     * @param UrlPolicy $policy Which hosts may be asked.
     * @param Uri|null $from The playlist that the address is from.
     * @param float|null $deadline When it has to be done, from microtime(true), if that is sooner than `maxTime` allows.
     *
     * @throws SourceUnavailableException
     */
    public function fetch(#[SensitiveParameter] string $url, UrlPolicy $policy, ?Uri $from = null, ?float $deadline = null): HlsFile
    {
        $deadline = min(microtime(true) + $this->maxTime, $deadline ?? INF);
        // Some servers compress playlists for everyone who does not refuse it.
        $opened = $this->opener->open($url, $policy, $deadline, $from, ['Accept-Encoding' => 'identity']);
        $body = $opened->response->getBody();
        $contents = '';

        try {
            while (strlen($contents) < self::MOST_BYTES && ! $body->eof()) {
                if (microtime(true) >= $deadline) {
                    throw new SourceUnavailableException("{$opened->url->getHost()} took too long.");
                }

                $contents .= $body->read(min(65_536, self::MOST_BYTES - strlen($contents)));
            }

            return new HlsFile($opened->url, $contents, strlen($contents) < self::MOST_BYTES);
        } catch (SourceUnavailableException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            $message = microtime(true) >= $deadline ? "{$opened->url->getHost()} took too long." : 'The stream stopped.';

            throw new SourceUnavailableException($message, previous: $exception);
        } finally {
            $body->close();
        }
    }
}
