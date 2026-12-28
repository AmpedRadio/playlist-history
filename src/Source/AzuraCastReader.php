<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\MessageReaderInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use DateTimeImmutable;
use Override;

/**
 * Reads AzuraCast's "now playing" message, from its web hook or its API.
 *
 * docs/sources/azuracast.md describes the message. The playlist is used as the category, so that a playlist named
 * "Jingles" needs no further rules.
 */
final readonly class AzuraCastReader implements MessageReaderInterface
{
    public const string NAME = 'azuracast';

    #[Override]
    public function read(string $station, string $message): StationUpdate
    {
        $data = JsonMessage::decode($message, 'AzuraCast', 'is_online');
        $isOffAir = ! $data->get('is_online')->isTrue();

        return new StationUpdate(
            station: $station,
            current: $isOffAir ? null : $this->report($station, $data->get('now_playing'), $message),
            past: $data->get('song_history')->map(fn(JsonData $item): ?PlayReport => $this->report($station, $item)),
            isOffAir: $isOffAir,
            source: self::NAME,
        );
    }

    /**
     * @param string|null $message Only for the current item.
     */
    private function report(string $station, JsonData $item, ?string $message = null): ?PlayReport
    {
        $song = $item->get('song');
        $title = CleanText::from($song->get('title')->text()) ?? CleanText::from($song->get('text')->text());
        $id = $item->get('sh_id')->integer();
        $playedAt = $item->get('played_at')->integer();
        $songId = $song->get('id')->text();

        // A past item without a time has no place in the history.
        if ($title === null || trim($title, '- ') === '' || ($message === null && ! ($playedAt > 0))) {
            return null;
        }

        return new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            artist: $song->get('artist')->text(),
            startedAt: $playedAt > 0 ? DateTimeImmutable::createFromTimestamp($playedAt) : null,
            duration: $item->get('duration')->number(),
            album: $song->get('album')->text(),
            isrc: $song->get('isrc')->text(),
            category: $item->get('playlist')->text(),
            sourcePlayId: $id > 0 ? (string) $id : null,
            sourceTrackId: preg_match('/^[0-9a-f]{32}$/D', $songId ?? '') === 1 ? $songId : null,
            payload: $message,
            isPast: $message === null,
        );
    }
}
