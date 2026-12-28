<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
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
    public function __construct(
        private PlaylistHistory $history,
    ) {}

    /**
     * @return list<RecordedPlay> The new plays, the current one first. Empty when nothing changed.
     *
     * @throws StorageException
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
     * @throws StorageException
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
        return array_values(array_filter(
            array_map($this->history->record(...), $reports),
            static fn(RecordedPlay $recorded): bool => $recorded->isNew,
        ));
    }
}
