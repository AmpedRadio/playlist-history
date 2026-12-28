<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Export;

use AmpedRadio\PlaylistHistory\Exception\ExportException;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\LocalTime;
use AmpedRadio\PlaylistHistory\Play\Period;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayDetails;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use DateTimeImmutable;

/**
 * Writes what a station played to a CSV file, the oldest first:
 *
 *     $file = fopen('december.csv', 'w');
 *     new CsvExport($history)->write('wxyz', '2026-12-01', '2026-12-31', $file);
 *
 * It reads one day at a time, so that years of history do not fill the memory.
 */
final readonly class CsvExport
{
    private const int PAGE = 100;

    public function __construct(
        private PlaylistHistory $history,
        private CsvFormat $format = new CsvFormat(),
    ) {}

    /**
     * @param string $first The first day in the station's own time zone, such as "2026-12-01".
     * @param string $last This day is included, such as "2026-12-31".
     * @param resource $file An open file, or `php://output` to send it to a browser. It is not closed.
     * @param list<ItemType> $types
     *
     * @return int How many plays were written. Hidden plays are left out.
     *
     * @throws InvalidArgumentException when a day is not a date, the last is before the first, or the file is not open
     * @throws ExportException
     * @throws StorageException
     */
    public function write(string $station, string $first, string $last, mixed $file, array $types = ItemType::PUBLIC): int
    {
        if (! is_resource($file)) {
            throw new InvalidArgumentException('The file is not open.');
        }

        $local = $this->history->localTime($station);
        $all = $local->days($first, $last);
        $count = 0;

        if ($this->format->hasByteOrderMark) {
            $this->check(@fwrite($file, "\u{FEFF}"));
        }

        $this->line($file, $this->headings());

        $day = $local->day($first);

        while ($day->from < $all->until) {
            $plays = $this->plays($station, $day, $types);

            foreach ($plays as $details) {
                $this->line($file, array_map(fn(CsvColumn $column): string => $this->value($column, $details, $local), array_values($this->format->columns)));
                $count++;
            }

            $nextDay = $day->until;

            if ($plays === []) {
                // There may be years without anything.
                $next = $this->history->next($station, $day->until->modify('-1 millisecond'));

                if ($next === null) {
                    break;
                }

                $nextDay = $next->startedAt;
            }

            $day = $local->day($local->of($nextDay)->format('Y-m-d'));
        }

        return $count;
    }

    /**
     * @param list<ItemType> $types
     *
     * @return list<PlayDetails> The oldest first.
     */
    private function plays(string $station, Period $day, array $types): array
    {
        $plays = [];
        $olderThan = null;

        do {
            $page = $this->history->search(new PlayQuery($station, $day->from, $day->until, types: $types, limit: self::PAGE, olderThan: $olderThan));
            // Original messages can be large, and are not in the file.
            $plays = [...$plays, ...array_map(static fn(Play $play): Play => $play->withoutPayload(), $page->plays)];
            $olderThan = $page->next;
        } while ($olderThan !== null);

        return $this->history->details(array_reverse($plays));
    }

    /**
     * @return list<string>
     */
    private function headings(): array
    {
        $headings = [];

        foreach ($this->format->columns as $heading => $column) {
            $headings[] = is_string($heading) ? $heading : $column->value;
        }

        return $headings;
    }

    private function value(CsvColumn $column, PlayDetails $details, LocalTime $local): string
    {
        $play = $details->play;

        return match ($column) {
            CsvColumn::Date => $local->of($play->startedAt)->format($this->format->dateFormat),
            CsvColumn::Start => $local->of($play->startedAt)->format($this->format->timeFormat),
            CsvColumn::End => $play->endedAt === null ? '' : $local->of($play->endedAt)->format($this->format->timeFormat),
            CsvColumn::Played => $play->endedAt === null ? '' : $this->length($this->seconds($play->startedAt, $play->endedAt)),
            CsvColumn::Length => $play->duration === null ? '' : $this->length((int) round($play->duration)),
            CsvColumn::Artist => $this->text($details->artist),
            CsvColumn::Title => $this->text($details->title),
            CsvColumn::Album => $this->text($details->album),
            CsvColumn::Label => $this->text($details->label),
            CsvColumn::Isrc => $this->text($details->isrc),
            CsvColumn::Type => $play->type->value,
            CsvColumn::Category => $this->text($play->category),
            CsvColumn::Source => $this->text($play->source),
            CsvColumn::StartUtc => $play->startedAt->format('Y-m-d\TH:i:s\Z'),
            CsvColumn::OriginalArtist => $this->text($play->originalArtist),
            CsvColumn::OriginalTitle => $this->text($play->originalTitle),
            CsvColumn::PlayId => $play->id,
        };
    }

    /**
     * Whole seconds, so that it fits the start and end in the same line.
     */
    private function seconds(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        return max(0, $end->getTimestamp() - $start->getTimestamp());
    }

    /**
     * With hours, because a spreadsheet takes "4:54" for almost five hours.
     */
    private function length(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }

    private function text(?string $text): string
    {
        $text ??= '';

        if (! $this->format->escapesFormulas) {
            return $text;
        }

        // A spreadsheet that expects another separator starts a new cell in the middle of a name. Some know wide signs too.
        return preg_replace('/(^|[;,|\t\r\n])(["\s\p{C}]*)([=+\-@＝＋－＠])/u', "$1$2'$3", $text) ?? "'{$text}";
    }

    /**
     * @param resource $file
     * @param list<string> $values
     */
    private function line(mixed $file, array $values): void
    {
        $this->check(@fputcsv($file, $values, $this->format->separator, escape: '', eol: "\r\n"));
    }

    /**
     * PHP only gives a notice when writing fails, which is hidden because this says it better.
     */
    private function check(int|false $written): void
    {
        if ($written === false || $written === 0) {
            throw new ExportException('The CSV file could not be written. The disk may be full, or the file is only open for reading.');
        }
    }
}
