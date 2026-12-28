<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Receiver;

use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Receiver\StationUpdate;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Tests\FakeClock;
use AmpedRadio\PlaylistHistory\Tests\FakeHttpClient;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[Test]
    public function it_reads_the_newest_items_of_a_very_long_list(): void
    {
        $start = new DateTimeImmutable('2026-12-27 01:00:00 UTC');
        $past = array_map(
            static fn(int $number): PlayReport => new PlayReport('wxyz', 'test', "Song {$number}", startedAt: $start->modify("+{$number} minutes"), isPast: true),
            range(0, 509),
        );
        $added = $this->receiver->receive(new StationUpdate('wxyz', past: $past));

        self::assertCount(500, $added);
        self::assertSame(['Song 509', 'Song 10'], [$added[0]->play->title, $added[499]->play->title]);
    }

    #[Test]
    public function it_skips_past_items_from_the_future(): void
    {
        $past = array_map(
            static fn(string $time): PlayReport => new PlayReport('wxyz', 'test', "Old {$time}", startedAt: new DateTimeImmutable("2026-12-27 {$time} UTC"), isPast: true),
            ['11:50:00', '17:00:00'],
        );
        $this->receiver->receive(new StationUpdate('wxyz', new PlayReport('wxyz', 'test', 'Now'), $past));

        self::assertSame(['12:00:10 Now', '11:50:00 Old 11:50:00'], $this->all());
        self::assertSame('Now', $this->history->nowPlaying('wxyz')?->title);
    }

    #[Test]
    public function it_keeps_what_is_playing_when_that_was_also_played_before(): void
    {
        $past = array_map(
            static fn(string $title, string $time): PlayReport => new PlayReport('wxyz', 'test', $title, startedAt: new DateTimeImmutable("2026-12-27 {$time} UTC"), isPast: true),
            ['Ident', 'Song'],
            ['11:50:00', '11:51:00'],
        );
        $this->receiver->receive(new StationUpdate('wxyz', new PlayReport('wxyz', 'test', 'Ident'), $past));

        self::assertSame(['12:00:10 Ident', '11:51:00 Song', '11:50:00 Ident'], $this->all());
        self::assertSame('Ident', $this->history->nowPlaying('wxyz')?->title);
    }

    /**
     * @param list<string> $titles
     */
    #[Test]
    #[TestWith([['One', 'Two', 'Three']], 'oldest first')]
    #[TestWith([['Three', 'Two', 'One']], 'newest first')]
    public function it_keeps_items_with_the_same_start_in_order(array $titles): void
    {
        $times = ['One' => '11:50:00', 'Two' => '11:55:00', 'Three' => '11:55:00'];
        $past = array_map(
            static fn(string $title): PlayReport => new PlayReport('wxyz', 'test', $title, startedAt: new DateTimeImmutable("2026-12-27 {$times[$title]} UTC"), isPast: true),
            $titles,
        );
        $this->receiver->receive(new StationUpdate('wxyz', past: $past));
        $this->receiver->receive(new StationUpdate('wxyz', past: array_reverse($past)));

        self::assertSame(['11:55:00 Three', '11:55:00 Two', '11:50:00 One'], $this->all());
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
