<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\StreamHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Uri\Rfc3986\Uri;

/**
 * Opens the address of a stream, and follows it only to hosts that are listed.
 */
final readonly class UrlOpener
{
    private const int MOST_REDIRECTS = 5;

    public function __construct(
        private ClientInterface $client,
        private string $userAgent,
    ) {}

    /**
     * A client that gives the answer while it is still coming in, and does not follow redirects by itself.
     */
    public static function client(float $maxTime): ClientInterface
    {
        // Guzzle's usual handler would wait for the end of the stream.
        return new Client([
            'handler' => HandlerStack::create(new StreamHandler()),
            'stream' => true,
            'allow_redirects' => false,
            'decode_content' => false,
            'timeout' => $maxTime,
            // One read that hangs cannot use much more than the time there is.
            'read_timeout' => min($maxTime, 5.0),
        ]);
    }

    /**
     * @param float $deadline From microtime(true).
     * @param Uri|null $from Where the address was found, when it can be a relative one.
     * @param array<string, string> $headers
     *
     * @throws SourceUnavailableException
     */
    public function open(string $url, UrlPolicy $policy, float $deadline, ?Uri $from = null, array $headers = []): OpenedUrl
    {
        for ($redirects = 0; $redirects <= self::MOST_REDIRECTS && microtime(true) < $deadline; $redirects++) {
            try {
                $from = $policy->check($url, $from);
            } catch (UrlNotAllowedException $exception) {
                throw new SourceUnavailableException("The stream sent us to another address, which was not followed. {$exception->getMessage()}", previous: $exception);
            }

            $host = $from->getHost();

            try {
                $response = $this->client->sendRequest(new Request('GET', $from->toString(), [...$headers, 'User-Agent' => $this->userAgent]));
            } catch (ClientExceptionInterface $exception) {
                throw new SourceUnavailableException("{$host} could not be reached, or gave an answer that is not HTTP.", previous: $exception);
            }

            $status = $response->getStatusCode();

            if ($status === 200) {
                return new OpenedUrl($from, $response);
            }

            $response->getBody()->close();
            $url = $response->getHeaderLine('Location');

            if (! in_array($status, [301, 302, 303, 307, 308], true) || $url === '') {
                throw new SourceUnavailableException("{$host} answered with status {$status}.");
            }
        }

        throw new SourceUnavailableException('The stream sent us to another address too many times, or took too long.');
    }
}
