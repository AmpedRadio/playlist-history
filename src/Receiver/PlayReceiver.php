<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Exception\UnusableTimeException;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

/**
 * Puts what services say in the history.
 *
 * Some services send a message when something changes, and others have to be asked every few seconds:
 *
 *     $receiver = new PlayReceiver($history);
 *     $receiver->receive(new AzuraCastReader()->read('wxyz', $requestBody));
 *     $receiver->poll('wxyz', new RadioCoSource('s7ee52dd88'));
 */
final readonly class PlayReceiver
{
    /** Services send up to a few dozen. The oldest are left out when there are more. */
    private const int MOST_PAST = 500;

    public function __construct(
        private PlaylistHistory $history,
    ) {}

    /**
     * @return list<RecordedPlay> The new plays, the current one first. Empty when nothing changed.
     *
     * @throws StorageException
     * @throws UnusableTimeException when the current item is marked as past, and has no usable start
     */
    public function receive(StationUpdate $update): array
    {
        if ($update->isOffAir) {
            $this->history->stop($update->station, source: $update->source);

            return $this->add($update->past);
        }

        if ($update->current === null) {
            return $this->add($update->past);
        }

        $current = $this->history->record($update->current);

        // Items can only have been missed when something new is playing.
        return $current->isNew ? [$current, ...$this->add($update->past)] : [];
    }

    /**
     * Asks a service what is playing. Call this every 15 seconds or so for each station.
     *
     * When this fails while getting the history, the current item is already saved. The history is asked for again
     * when the next item starts.
     *
     * @return list<RecordedPlay> The new plays, the current one first. Empty when nothing changed.
     *
     * @throws SourceUnavailableException
     * @throws UnreadableMessageException
     * @throws InvalidArgumentException when the station ID cannot be used
     * @throws StorageException
     * @throws UnusableTimeException when the current item is marked as past, and has no usable start
     */
    public function poll(string $station, SourceInterface $source): array
    {
        $new = $this->receive($source->latest($station));

        return $new !== [] && $source instanceof HistorySourceInterface ? [...$new, ...$this->add($source->history($station))] : $new;
    }

    /**
     * @param list<PlayReport> $reports
     *
     * @return list<RecordedPlay>
     */
    private function add(array $reports): array
    {
        $new = [];

        foreach ($this->newestFirst($reports) as $report) {
            try {
                $recorded = $this->history->record($report);
            } catch (UnusableTimeException) {
                // The clock of the service is wrong. There is no telling where this item belongs.
                continue;
            }

            if ($recorded->isNew) {
                $new[] = $recorded;
            }
        }

        return $new;
    }

    /**
     * Services send their list in either order. Of items with the same start, the one that was played first comes first.
     *
     * @param list<PlayReport> $reports
     *
     * @return list<PlayReport>
     */
    private function newestFirst(array $reports): array
    {
        $isOldestFirst = $reports !== [] && array_first($reports)->startedAt < array_last($reports)->startedAt;
        $reports = $isOldestFirst ? $reports : array_reverse($reports);
        usort($reports, static fn(PlayReport $a, PlayReport $b): int => $b->startedAt <=> $a->startedAt);

        return array_slice($reports, 0, self::MOST_PAST);
    }
}
