<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlaylistHistoryExceptionInterface;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\StreamHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Listens to a stream until it says what is playing, and then hangs up.
 *
 * Servers put a short text in between the sound when a player asks for it. The sound itself is thrown away. A stream
 * never ends, so the time and the number of bytes are limited.
 *
 * Many streams send players on to another server. That is only followed to hosts that you list.
 */
final readonly class StreamInfoFetcher
{
    private const int MOST_REDIRECTS = 5;

    private const int MOST_BYTES = 1_000_000;

    private ClientInterface $client;

    /**
     * @param ClientInterface|null $client Your own has to give the answer while it is still coming in, and not follow redirects.
     * @param string $userAgent Name your app, so that a station can tell who is listening.
     * @param float $maxTime About how many seconds it may take in all.
     *
     * @throws InvalidArgumentException when the time makes no sense
     */
    public function __construct(
        ?ClientInterface $client = null,
        private string $userAgent = 'playlist-history',
        private float $maxTime = 15.0,
    ) {
        if (! is_finite($maxTime) || $maxTime <= 0.0) {
            throw new InvalidArgumentException('maxTime must be more than 0 seconds.');
        }

        // Guzzle's usual handler would wait for the end of the stream.
        $this->client = $client ?? new Client([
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
     * @param UrlPolicy $policy Which hosts may be asked.
     *
     * @return string Such as "StreamTitle='Santana - Smooth';", or empty when the stream did not say anything in time.
     *
     * @throws SourceUnavailableException
     * @throws UnreadableMessageException when this is not a stream that can say what is playing
     */
    public function fetch(string $url, UrlPolicy $policy): string
    {
        $deadline = microtime(true) + $this->maxTime;
        $response = $this->open($url, $policy, $deadline);
        $body = $response->getBody();

        try {
            $interval = $response->getHeaderLine('icy-metaint');

            if (preg_match('/^[1-9]\d{0,5}$/D', $interval) !== 1) {
                throw new UnreadableMessageException('This address does not say what is playing. It may be a playlist, or a stream that does not support it.');
            }

            return $this->listen($body, (int) $interval, $deadline);
        } catch (PlaylistHistoryExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            throw new SourceUnavailableException('The stream stopped.', previous: $exception);
        } finally {
            $body->close();
        }
    }

    private function open(string $url, UrlPolicy $policy, float $deadline): ResponseInterface
    {
        $from = null;

        for ($redirects = 0; $redirects <= self::MOST_REDIRECTS && microtime(true) < $deadline; $redirects++) {
            try {
                $from = $policy->check($url, $from);
            } catch (UrlNotAllowedException $exception) {
                throw new SourceUnavailableException("The stream sent us to another address, which was not followed. {$exception->getMessage()}", previous: $exception);
            }

            $host = $from->getHost();

            try {
                $response = $this->client->sendRequest(new Request('GET', $from->toString(), ['Icy-MetaData' => '1', 'User-Agent' => $this->userAgent]));
            } catch (ClientExceptionInterface $exception) {
                throw new SourceUnavailableException("{$host} could not be reached, or gave an answer that is not HTTP.", previous: $exception);
            }

            $status = $response->getStatusCode();

            if ($status === 200) {
                return $response;
            }

            $response->getBody()->close();
            $url = $response->getHeaderLine('Location');

            if (! in_array($status, [301, 302, 303, 307, 308], true) || $url === '') {
                throw new SourceUnavailableException("{$host} answered with status {$status}.");
            }
        }

        throw new SourceUnavailableException('The stream sent us to another address too many times, or took too long.');
    }

    /**
     * After every so many bytes of sound comes one byte with the length of the text, in steps of 16. It is 0 when
     * nothing changed, but the first ones should say what is playing now.
     */
    private function listen(StreamInterface $body, int $interval, float $deadline): string
    {
        for ($left = self::MOST_BYTES; $left > $interval; $left -= $interval) {
            $sound = $this->read($body, $interval, $deadline);
            $length = $sound === null ? null : $this->read($body, 1, $deadline);
            $text = $length === null ? null : $this->read($body, ord($length) * 16, $deadline);

            if ($text === null) {
                // It works, but has had nothing to say so far.
                if ($left < self::MOST_BYTES) {
                    return '';
                }

                throw new SourceUnavailableException("The stream sent too little in {$this->maxTime} seconds to know what is playing.");
            }

            $text = rtrim($text, "\0");

            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * @return string|null Null when the time is up.
     */
    private function read(StreamInterface $body, int $length, float $deadline): ?string
    {
        $bytes = '';

        while (strlen($bytes) < $length) {
            if (microtime(true) >= $deadline) {
                return null;
            }

            $more = $body->read(min(8_192, $length - strlen($bytes)));

            if ($more === '' && $body->eof()) {
                throw new SourceUnavailableException('The stream stopped.');
            }

            $bytes .= $more;
        }

        return $bytes;
    }
}
