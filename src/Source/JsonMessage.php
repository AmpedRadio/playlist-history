<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\TrackMetadata\Http\JsonData;
use DateMalformedStringException;
use DateTimeImmutable;
use JsonException;

/**
 * Reads JSON messages without trusting what is in them.
 */
final readonly class JsonMessage
{
    /**
     * @param string $service The service's name, for the error.
     * @param string $key A key that every message of this kind has.
     *
     * @throws UnreadableMessageException
     */
    public static function decode(string $message, string $service, string $key): JsonData
    {
        try {
            $data = json_decode($message, associative: true, flags: JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (JsonException $exception) {
            throw new UnreadableMessageException("This is not JSON from {$service}: {$exception->getMessage()}.", previous: $exception);
        }

        if (! is_array($data) || ! array_key_exists($key, $data)) {
            throw new UnreadableMessageException("This is not a message from {$service}: \"{$key}\" is missing.");
        }

        return new JsonData($data);
    }

    /**
     * A time such as "2026-12-28T00:00:03+00:00". Without a time zone it gives null, because it could be hours off.
     */
    public static function time(JsonData $value): ?DateTimeImmutable
    {
        $text = $value->text() ?? '';

        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)$/D', $text) !== 1) {
            return null;
        }

        try {
            return new DateTimeImmutable($text);
        } catch (DateMalformedStringException) {
            // It looked like a time, but there is no such day or hour.
            return null;
        }
    }
}
