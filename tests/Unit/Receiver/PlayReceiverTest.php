<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Receiver;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlayReceiverTest extends TestCase
{
    private FakeClock $clock;

    private PlaylistHistory $history;

    private PlayReceiver $receiver;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new FakeClock('12:00:10');
        $this->history = new PlaylistHistory(new MemoryPlayStorage(), clock: $this->clock);
        $this->receiver = new PlayReceiver($this->history);
    }

    #[Test]
    public function it_records_a_message_with_what_was_missed(): void
    {
        $update = new AzuraCastReader()->read('wxyz', $this->fixture('azuracast-nowplaying'));

        self::assertCount(3, $this->receiver->receive($update));
        self::assertSame([], $this->receiver->receive($update));
        self::assertSame(['12:00:00 Smooth', '11:59:52 WXYZ Sweeper 4', '11:55:45 Thank You'], $this->all());
        self::assertSame(['Smooth', 'Thank You'], array_map(static fn(Play $play): string => $play->title, $this->history->recent('wxyz')));
        self::assertSame('Smooth', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    public function it_stops_when_the_station_is_off_air(): void
    {
        $this->receiver->receive(new AzuraCastReader()->read('wxyz', $this->fixture('azuracast-nowplaying')));
        $this->receiver->receive(new StationUpdate('wxyz', isOffAir: true));

        self::assertNull($this->history->nowPlaying('wxyz'));
    }

    #[Test]
    public function it_changes_nothing_when_a_message_does_not_say_what_is_playing(): void
    {
        $this->receiver->receive(new AzuraCastReader()->read('wxyz', $this->fixture('azuracast-nowplaying')));

        self::assertSame([], $this->receiver->receive(new StationUpdate('wxyz')));
        self::assertSame('Smooth', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    public function it_asks_for_the_history_only_when_something_new_is_playing(): void
    {
        $client = new FakeHttpClient($this->fixture('radio-co-status'), $this->fixture('radio-co-history'), $this->fixture('radio-co-status'));
        $source = new RadioCoSource('s7ee52dd88', new MessageFetcher($client));

        self::assertCount(3, $this->receiver->poll('wxyz', $source));
        self::assertSame([], $this->receiver->poll('wxyz', $source));
        self::assertCount(3, $client->requests);
        self::assertSame(['12:00:00 Smooth', '11:55:45 Thank You', '11:51:45 Porcelain'], $this->all());
    }

    #[Test]
    public function it_keeps_the_current_item_when_the_history_fails(): void
    {
        $client = new FakeHttpClient($this->fixture('radio-co-status'), new Response(500));

        try {
            $this->receiver->poll('wxyz', new RadioCoSource('s7ee52dd88', new MessageFetcher($client)));
            self::fail('The failure was not reported.');
        } catch (SourceUnavailableException) {
            self::assertSame(['12:00:00 Smooth'], $this->all());
        }
    }

    /**
     * @return list<string> Newest first.
     */
    private function all(): array
    {
        return array_map(
            static fn(Play $play): string => "{$play->startedAt->format('H:i:s')} {$play->title}",
            $this->history->search(new PlayQuery('wxyz', types: ItemType::cases()))->plays,
        );
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/../../fixtures/{$name}.json");
    }
}
