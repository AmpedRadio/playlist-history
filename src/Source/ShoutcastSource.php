<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Http\ServerAddress;
use AmpedRadio\PlaylistHistory\Play\CleanText;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Receiver\HistorySourceInterface;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\TrackMetadata\Http\JsonData;
use DateTimeImmutable;
use Override;

/**
 * Asks a SHOUTcast 2 server what one of its streams is playing.
 *
 * docs/sources/shoutcast.md describes the messages. SHOUTcast only knows a text, usually "Artist - Title". The start
 * time comes from its history.
 */
final readonly class ShoutcastSource implements HistorySourceInterface
{
    public const string NAME = 'shoutcast';

    private string $server;

    /**
     * @param string $server The address of the server, such as "https://stream.example.com:8000". Never let visitors choose it.
     * @param int $streamId The stream's number on the server, which SHOUTcast calls "sid".
     * @param bool $hasHistory False when the server does not show its history to everyone.
     *
     * @throws InvalidArgumentException when the address is not a web address, or the number is lower than 1
     */
    public function __construct(
        string $server,
        private int $streamId = 1,
        private bool $hasHistory = true,
        private MessageFetcher $fetcher = new MessageFetcher(),
    ) {
        if ($streamId < 1) {
            throw new InvalidArgumentException('The stream ID must be 1 or higher.');
        }

        $this->server = ServerAddress::from($server);
    }

    #[Override]
    public function latest(string $station): StationUpdate
    {
        $message = $this->fetcher->fetch("{$this->server}/stats?sid={$this->streamId}&json=1");
        $data = JsonMessage::decode($message, 'SHOUTcast', 'streamstatus');

        return $data->get('streamstatus')->integer() === 1
            ? new StationUpdate($station, current: $this->report($station, $data->get('songtitle'), payload: $message))
            : new StationUpdate($station, isOffAir: true, source: self::NAME);
    }

    #[Override]
    public function history(string $station): array
    {
        if (! $this->hasHistory) {
            return [];
        }

        $message = $this->fetcher->fetch("{$this->server}/played?sid={$this->streamId}&type=json");

        return JsonMessage::decodeList($message, 'SHOUTcast')->map(function (JsonData $item) use ($station): ?PlayReport {
            $playedAt = $item->get('playedat')->integer();

            // An item without a time has no place in the history.
            return $playedAt > 0 ? $this->report($station, $item->get('title'), DateTimeImmutable::createFromTimestamp($playedAt)) : null;
        });
    }

    private function report(string $station, JsonData $text, ?DateTimeImmutable $startedAt = null, ?string $payload = null): ?PlayReport
    {
        $title = CleanText::from($text->text());

        return $title === null || trim($title, '- ') === '' ? null : new PlayReport(
            station: $station,
            source: self::NAME,
            title: $title,
            startedAt: $startedAt,
            payload: $payload,
            isPast: $payload === null,
        );
    }
}
