<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\ConnectionException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response;
use Override;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/**
 * Gives an answer while it is still coming in, so that whoever reads it decides how much is enough.
 *
 * The time limit is for everything together: connecting, the headers and the body. Redirects are not followed, and
 * nothing is decompressed, because a small answer can grow without end that way.
 *
 * @internal
 */
final readonly class StreamingClient implements ClientInterface
{
    public function __construct(
        private float $maxTime,
    ) {}

    #[Override]
    public function sendRequest(#[SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        $transfer = new Transfer($request, $this->maxTime);

        if (! $transfer->waitForHeaders()) {
            throw new ConnectionException($transfer->error() ?? 'The answer stopped before it began.');
        }

        $body = new PumpStream(static function () use ($transfer): string|false {
            $bytes = $transfer->read();

            if ($bytes === '' && $transfer->error() !== null) {
                throw new ConnectionException($transfer->error());
            }

            return $bytes === '' ? false : $bytes;
        });

        return new Response($transfer->status(), $transfer->headers(), FnStream::decorate($body, ['close' => $transfer->hangUp(...)]));
    }
}
