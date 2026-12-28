<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use Uri\Rfc3986\Uri;

/**
 * Checks the address of a server that you run or use.
 *
 * It may be inside your own network, so never let visitors choose it.
 *
 * @internal
 */
final readonly class ServerAddress
{
    /**
     * @return string Without a slash at the end.
     *
     * @throws InvalidArgumentException when it is not a web address, or has a password in it
     */
    public static function from(string $server): string
    {
        $address = preg_match('/^https?:\/\/[^\s?#@]+$/iD', $server) === 1 ? Uri::parse($server) : null;
        $port = $address?->getPort() ?? 443;

        if ($address === null || ($address->getHost() ?? '') === '' || $port < 1 || $port > 65_535) {
            throw new InvalidArgumentException('The server must be a web address, such as "https://radio.example.com".');
        }

        return rtrim($server, '/');
    }
}
