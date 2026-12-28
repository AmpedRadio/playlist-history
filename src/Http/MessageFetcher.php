<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use SensitiveParameter;

/**
 * Asks a service for a message. Redirects are not followed, and an answer that is too large is refused.
 */
final readonly class MessageFetcher
{
    private const int LARGEST_MESSAGE = 1_000_000;

    /** In seconds. */
    private const float MAX_TIME = 10.0;

    private ClientInterface $client;

    /**
     * @param ClientInterface|null $client Your own needs a limit for time and size, and may not follow redirects.
     * @param string $userAgent Name your app, so that a service can tell who is asking.
     */
    public function __construct(
        ?ClientInterface $client = null,
        private string $userAgent = 'playlist-history',
    ) {
        $this->client = $client ?? new StreamingClient(self::MAX_TIME);
    }

    /**
     * @throws InvalidArgumentException when the address is not one
     * @throws SourceUnavailableException
     */
    public function fetch(#[SensitiveParameter] string $url): string
    {
        try {
            // A small compressed answer can become a very large one.
            $request = new Request('GET', $url, ['Accept' => 'application/json', 'Accept-Encoding' => 'identity', 'User-Agent' => $this->userAgent]);
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidArgumentException('This is not an address that can be opened.', previous: $exception);
        }

        $host = $request->getUri()->getHost();

        try {
            $response = $this->client->sendRequest($request);

            if ($response->getStatusCode() !== 200) {
                throw new SourceUnavailableException("{$host} answered with status {$response->getStatusCode()}.");
            }

            if (! in_array(strtolower($response->getHeaderLine('Content-Encoding')), ['', 'identity'], true)) {
                throw new SourceUnavailableException("{$host} sent a compressed answer, although it was asked not to.");
            }

            $body = $response->getBody();
            $message = '';

            while (! $body->eof() && strlen($message) <= self::LARGEST_MESSAGE) {
                $message .= $body->read(65_536);
            }
        } catch (SourceUnavailableException $exception) {
            throw $exception;
        } catch (ClientExceptionInterface|RuntimeException $exception) {
            throw new SourceUnavailableException("{$host} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        $body->close();

        if (strlen($message) > self::LARGEST_MESSAGE) {
            throw new SourceUnavailableException("{$host} sent more than " . self::LARGEST_MESSAGE . ' bytes.');
        }

        return $message;
    }
}
