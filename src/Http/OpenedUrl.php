<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use Psr\Http\Message\ResponseInterface;
use Uri\Rfc3986\Uri;

/**
 * An answer that may still be coming in, and the address it came from in the end.
 *
 * @internal
 */
final readonly class OpenedUrl
{
    public function __construct(
        public Uri $url,
        public ResponseInterface $response,
    ) {}
}
