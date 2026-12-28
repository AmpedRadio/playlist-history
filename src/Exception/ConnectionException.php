<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * Thrown when a server cannot be reached, takes too long, or sends something that is not HTTP.
 *
 * @internal Sources turn this into a SourceUnavailableException.
 */
final class ConnectionException extends RuntimeException implements ClientExceptionInterface {}
