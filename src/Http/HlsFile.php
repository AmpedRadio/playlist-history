<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use Uri\Rfc3986\Uri;

/**
 * A playlist or a piece of sound from an HLS stream.
 */
final readonly class HlsFile
{
    /**
     * @param Uri $url Where it came from in the end. Addresses inside a playlist start from here.
     * @param bool $isComplete False when it was too large, and the rest was not downloaded.
     */
    public function __construct(
        public Uri $url,
        public string $contents,
        public bool $isComplete = true,
    ) {}
}
