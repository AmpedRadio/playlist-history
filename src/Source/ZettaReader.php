<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\MessageReaderInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use Dom\Element;
use Override;

/**
 * Reads what RCS Zetta sends, in its "Zetta Full" or "Zetta Lite" format.
 *
 * docs/sources/zetta.md describes both. A message can hold several items, from what just played to what comes next.
 * Items that have not started yet are left out, because they can still change.
 */
final readonly class ZettaReader implements MessageReaderInterface
{
    public const string NAME = 'zetta';

    /** "Link" is what Zetta calls the elements between songs. */
    private const array TYPES = [
        'song' => ItemType::Song,
        'spot' => ItemType::Ad,
        'link' => ItemType::Other,
    ];

    #[Override]
    public function read(string $station, string $message): StationUpdate
    {
        $text = XmlMessage::text($message);
        $root = XmlMessage::decode($text, 'Zetta', ['ZettaClipboard', 'ZettaLite']);
        $events = array_values(iterator_to_array($root->getElementsByTagName('LogEvent')));
        $started = array_values(array_filter($events, $this->hasStarted(...)));
        $current = array_find(array_reverse($started), $this->isLastStarted(...)) ?? array_last($started);

        // Some messages do not say which item has started. The first one is playing then.
        if ($current === null && $events !== [] && $this->attribute($events[0], 'Status') === null) {
            $current = $events[0];
        }

        $past = [];

        foreach ($started as $event) {
            if ($event === $current) {
                break;
            }

            $past[] = $this->report($station, $event);
        }

        return new StationUpdate(
            station: $station,
            current: $current === null ? null : $this->report($station, $current, $text),
            past: array_values(array_filter($past)),
        );
    }

    private function hasStarted(Element $event): bool
    {
        return $this->isLastStarted($event)
            || $this->attribute($event, 'Status') === 'CURRENT'
            || $this->attribute($event, 'StatusCode') === '2';
    }

    private function isLastStarted(Element $event): bool
    {
        return $this->attribute($event, 'LastStarted') === 'true';
    }

    /**
     * @param string|null $message Only for the current item.
     */
    private function report(string $station, Element $event, ?string $message = null): ?PlayReport
    {
        // Without one, it is a task for Zetta itself, such as a change to live assist.
        $asset = $event->getElementsByTagName('Asset')->item(0);
        $title = $asset === null ? null : CleanText::from($this->attribute($asset, 'Title'));
        $startedAt = IsoTime::parse($this->attribute($event, 'AirStarttime', 'StartTime'));

        // A past item without a time has no place in the history.
        if ($asset === null || $title === null || ($message === null && $startedAt === null)) {
            return null;
        }

        $kind = $this->attribute($asset, 'AssetTypeName', 'Type');
        $type = self::TYPES[strtolower($kind ?? '')] ?? ItemType::Unknown;
        $id = $this->attribute($event, 'LogEventID', 'ZettaId');

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $this->names($asset, 'Artist'),
            type: $type,
            startedAt: $startedAt,
            duration: $this->duration($event, $asset),
            album: $this->names($asset, 'Album'),
            label: $this->attribute($asset, 'Label'),
            isrc: $this->attribute($asset, 'ISRC'),
            category: $this->category($asset) ?? $kind,
            // Items that were not in the log all have the ID 0.
            sourcePlayId: $this->id($id),
            sourceTrackId: $this->id($this->attribute($asset, 'AssetID', 'ZettaId')),
            payload: $message,
            isPast: $message === null,
        );
    }

    /**
     * Zetta Full has an element for each name, and Zetta Lite has Artist1, Artist2 and so on.
     */
    private function names(Element $asset, string $kind): ?string
    {
        $names = [];

        foreach ($asset->getElementsByTagName($kind) as $element) {
            $names[] = $this->attribute($element, 'Name');
        }

        for ($number = 1; $number <= 9; $number++) {
            $names[] = $this->attribute($asset, "{$kind}{$number}");
        }

        $names = array_unique(array_filter($names, is_string(...)));

        return $names === [] ? null : ($kind === 'Artist' ? implode(' & ', $names) : array_first($names));
    }

    private function category(Element $asset): ?string
    {
        $element = $asset->getElementsByTagName('Category')->item(0);

        return $element === null ? $this->attribute($asset, 'Category') : $this->attribute($element, 'Name');
    }

    private function duration(Element $event, Element $asset): ?float
    {
        $resource = $asset->getElementsByTagName('Resource')->item(0);
        $seconds = $resource === null ? $this->attribute($asset, 'TotalLength') : $this->attribute($resource, 'Length');

        if (is_numeric($seconds) && (float) $seconds > 0.0) {
            return (float) $seconds;
        }

        // "02:40" or "1:02:40"
        return preg_match('/^(?:(\d{1,2}):)?(\d{1,2}):(\d\d)$/D', $this->attribute($event, 'Duration') ?? '', $match) === 1
            ? (float) ((int) $match[1] * 3600 + (int) $match[2] * 60 + (int) $match[3])
            : null;
    }

    private function id(?string $id): ?string
    {
        return preg_match('/^[1-9]\d{0,19}$/D', $id ?? '') === 1 ? $id : null;
    }

    /**
     * The first of these attributes that has a value.
     */
    private function attribute(Element $element, string ...$names): ?string
    {
        foreach ($names as $name) {
            $value = trim($element->getAttribute($name) ?? '');

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
