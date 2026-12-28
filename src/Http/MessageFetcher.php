<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use LengthException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Asks a service for a message. Redirects are not followed, and an answer that is too large is refused.
 */
final readonly class MessageFetcher
{
    private const int LARGEST_MESSAGE = 5_000_000;

    private ClientInterface $client;

    /**
     * @param ClientInterface|null $client Your own should have a time limit, and not follow redirects.
     * @param string $userAgent Name your app, so that a service can tell who is asking.
     */
    public function __construct(
        ?ClientInterface $client = null,
        private string $userAgent = 'playlist-history',
    ) {
        $this->client = $client ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 5,
            // Stops the download, instead of finding out afterwards.
            'progress' => static function (mixed $total, mixed $received): void {
                if ($received > self::LARGEST_MESSAGE) {
                    throw new LengthException('More than ' . self::LARGEST_MESSAGE . ' bytes.');
                }
            },
        ]);
    }

    /**
     * @throws SourceUnavailableException
     */
    public function fetch(string $url): string
    {
        $request = new Request('GET', $url, ['Accept' => 'application/json', 'User-Agent' => $this->userAgent]);
        $host = $request->getUri()->getHost();

        try {
            $response = $this->client->sendRequest($request);

            if ($response->getStatusCode() !== 200) {
                throw new SourceUnavailableException("{$host} answered with status {$response->getStatusCode()}.");
            }

            $body = $response->getBody();
            $message = '';

            while (! $body->eof() && strlen($message) <= self::LARGEST_MESSAGE) {
                $message .= $body->read(65_536);
            }
        } catch (SourceUnavailableException $exception) {
            throw $exception;
        } catch (ClientExceptionInterface|RuntimeException $exception) {
            if ($exception->getPrevious() instanceof LengthException) {
                throw $this->tooLarge($host);
            }

            throw new SourceUnavailableException("{$host} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if (strlen($message) > self::LARGEST_MESSAGE) {
            throw $this->tooLarge($host);
        }

        return $message;
    }

    private function tooLarge(string $host): SourceUnavailableException
    {
        return new SourceUnavailableException("{$host} sent more than " . self::LARGEST_MESSAGE . ' bytes.');
    }
}
