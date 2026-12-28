<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\TrackMetadata\Http\JsonData;
use JsonException;

/**
 * Reads JSON messages without trusting what is in them.
 *
 * @internal
 */
final readonly class JsonMessage
{
    /** In bytes. */
    private const int LARGEST = 1_000_000;

    /**
     * @param string $service The service's name, for the error.
     * @param string $key A key that every message of this kind has.
     *
     * @throws UnreadableMessageException
     */
    public static function decode(string $message, string $service, string $key): JsonData
    {
        $data = self::parse($message, $service);

        if (! is_array($data) || ! array_key_exists($key, $data)) {
            throw new UnreadableMessageException("This is not a message from {$service}: \"{$key}\" is missing.");
        }

        return new JsonData($data);
    }

    /**
     * @param string $service The service's name, for the error.
     *
     * @throws UnreadableMessageException
     */
    public static function decodeList(string $message, string $service): JsonData
    {
        $data = self::parse($message, $service);

        if (! is_array($data) || ! array_is_list($data)) {
            throw new UnreadableMessageException("This is not a list from {$service}.");
        }

        return new JsonData($data);
    }

    /**
     * The part of a message that is worth keeping, for the play's payload.
     *
     * @param list<string> $fields
     * @param array<string, string|null> $extra
     */
    public static function encode(JsonData $item, array $fields, array $extra = []): string
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field] = $item->get($field)->isTrue() ? true : $item->get($field)->text();
        }

        return json_encode([...$values, ...$extra], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @throws UnreadableMessageException
     */
    private static function parse(string $message, string $service): mixed
    {
        // In memory, JSON can take a hundred times as much.
        if (strlen($message) > self::LARGEST) {
            throw new UnreadableMessageException("This is too large for a message from {$service}.");
        }

        try {
            return json_decode($message, associative: true, flags: JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (JsonException $exception) {
            throw new UnreadableMessageException("This is not JSON from {$service}: {$exception->getMessage()}.", previous: $exception);
        }
    }
}
