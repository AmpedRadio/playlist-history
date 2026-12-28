<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\MessageReaderInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use DateTimeZone;
use Override;

/**
 * Reads what playout software sends to a web address of yours, when you can choose what it sends.
 *
 * docs/sources/web-request.md has the text to use in RadioBOSS, RadioDJ, mAirList, PlayIt Live and others. Pass the
 * end of the address, the form or the JSON:
 *
 *     new WebRequestReader()->read('wxyz', 'artist=Santana&title=Smooth&duration=294');
 *
 * Only the fields named here are read and kept, so a password in the address does not end up in the history.
 */
final readonly class WebRequestReader implements MessageReaderInterface
{
    public const string NAME = 'web';

    public const array FIELDS = [
        'title', 'artist', 'album', 'label', 'isrc', 'duration', 'duration_ms', 'started_at', 'ended_at', 'category', 'type', 'play_id',
        'track_id',
    ];

    private const int LONGEST_ID = 190;

    /** In bytes. */
    private const int LARGEST = 1_000_000;

    /**
     * @param string $source Your own name for where it comes from, such as "radioboss".
     * @param array<string, string> $fields Other names for the fields, for software that has its own, such as `['title' => 'song']`.
     * @param DateTimeZone|null $timeZone The zone of times that are sent without one. Without this, those are not used.
     *
     * @throws InvalidArgumentException when a field does not exist, or the source is empty or too long
     */
    public function __construct(
        private string $source = self::NAME,
        private array $fields = [],
        private ?DateTimeZone $timeZone = null,
    ) {
        $unknown = array_diff(array_keys($fields), self::FIELDS);

        if (trim($source) === '' || mb_strlen($source) > self::LONGEST_ID) {
            throw new InvalidArgumentException('The source must be text of 1 to ' . self::LONGEST_ID . ' characters.');
        }

        if ($unknown !== []) {
            throw new InvalidArgumentException('There is no field named "' . implode('" or "', $unknown) . '".');
        }
    }

    #[Override]
    public function read(string $station, string $message): StationUpdate
    {
        if (strlen($message) > self::LARGEST) {
            throw new UnreadableMessageException('This is too large for a web request about one item.');
        }

        $message = trim($message, "\u{FEFF} \t\r\n");
        $all = str_starts_with($message, '{') ? $this->json($message) : FormFields::parse($message);
        $values = [];

        foreach (self::FIELDS as $field) {
            $values[$field] = $all[$this->fields[$field] ?? $field] ?? null;
        }

        if ($values['title'] === null) {
            $name = $this->fields['title'] ?? 'title';

            throw new UnreadableMessageException("The web request does not have a \"{$name}\".");
        }

        $values = array_map(CleanText::from(...), $values);

        // Some software sends empty values when nothing is playing.
        if ($values['title'] === null) {
            return new StationUpdate($station);
        }

        $type = ItemType::tryFrom(strtolower($values['type'] ?? '')) ?? ItemType::Unknown;

        return new StationUpdate($station, current: new PlayReport(
            station: $station,
            source: $this->source,
            title: $values['title'],
            artist: $values['artist'],
            type: $type,
            startedAt: SentTime::parse($values['started_at'], $this->timeZone),
            endedAt: SentTime::parse($values['ended_at'], $this->timeZone),
            duration: $this->duration($values['duration'], $values['duration_ms']),
            album: $values['album'],
            label: $values['label'],
            isrc: $values['isrc'],
            // Software has its own words and numbers for the type. TypeRules can say what those mean.
            category: $values['category'] ?? ($type === ItemType::Unknown ? $values['type'] : null),
            sourcePlayId: $this->id($values['play_id']),
            sourceTrackId: $this->id($values['track_id']),
            payload: json_encode(array_filter($values, is_string(...)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ));
    }

    /**
     * @return array<string>
     */
    private function json(string $message): array
    {
        $data = json_decode($message, associative: true, flags: JSON_INVALID_UTF8_SUBSTITUTE);

        if (! is_array($data)) {
            throw new UnreadableMessageException('The web request is not valid JSON: ' . json_last_error_msg() . '.');
        }

        return array_map(
            static fn(mixed $value): string => is_scalar($value) && ! is_bool($value) ? (string) $value : '',
            array_filter($data, is_string(...), ARRAY_FILTER_USE_KEY),
        );
    }

    /**
     * Seconds, such as "294" or "294.5", or a length such as "4:54" or "01:04:54".
     */
    private function duration(?string $duration, ?string $milliseconds): ?float
    {
        // Some countries write "294,5".
        $duration = str_replace(',', '.', $duration ?? '');

        if (is_numeric($duration)) {
            return (float) $duration;
        }

        if (preg_match('/^(?:(\d{1,3}):)?(\d{1,3}):(\d\d(?:\.\d+)?)$/D', $duration, $match) === 1) {
            return (int) $match[1] * 3600 + (int) $match[2] * 60 + (float) $match[3];
        }

        return is_numeric($milliseconds) ? (float) $milliseconds / 1000 : null;
    }

    private function id(?string $id): ?string
    {
        // Zero is what software sends for items that are not in its library.
        return $id === '0' || mb_strlen($id ?? '') > self::LONGEST_ID ? null : $id;
    }
}
