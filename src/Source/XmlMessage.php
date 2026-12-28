<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;

/**
 * Reads XML messages without trusting what is in them.
 *
 * @internal
 */
final readonly class XmlMessage
{
    /** In bytes. */
    private const int LARGEST = 1_000_000;

    /**
     * The message as UTF-8. What its first line says about the encoding is often wrong, so that is not used.
     */
    public static function text(string $message): string
    {
        $encoding = match (true) {
            str_starts_with($message, "\xFF\xFE"), str_starts_with($message, "<\0") => 'UTF-16LE',
            str_starts_with($message, "\xFE\xFF"), str_starts_with($message, "\0<") => 'UTF-16BE',
            mb_check_encoding($message, 'UTF-8') => 'UTF-8',
            default => 'Windows-1252',
        };

        return trim((string) preg_replace('/^\x{FEFF}/u', '', mb_convert_encoding($message, 'UTF-8', $encoding)));
    }

    /**
     * @param string $text From `text()`.
     * @param string $service The service's name, for the error.
     * @param list<string> $names What the outer element can be called.
     *
     * @throws UnreadableMessageException
     */
    public static function decode(string $text, string $service, array $names): Element
    {
        if (strlen($text) > self::LARGEST) {
            throw new UnreadableMessageException("This is too large for a message from {$service}.");
        }

        // A document type can make a small message grow without end, or read files. These messages never have one.
        if (stripos($text, '<!DOCTYPE') !== false) {
            throw new UnreadableMessageException("This is not a message from {$service}: it has a document type.");
        }

        $text = (string) preg_replace('/^<\?xml[^>]*\?>/', '', $text);

        try {
            $root = $text === '' ? null : XMLDocument::createFromString($text, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING, 'UTF-8')->documentElement;
        } catch (DOMException $exception) {
            throw new UnreadableMessageException("This is not XML from {$service}: {$exception->getMessage()}.", previous: $exception);
        }

        if ($root === null || ! in_array($root->localName, $names, strict: true)) {
            throw new UnreadableMessageException("This is not a message from {$service}: it must start with " . implode(' or ', $names) . '.');
        }

        return $root;
    }
}
