<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Source;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Source\WebRequestReader;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WebRequestReaderTest extends TestCase
{
    #[Test]
    #[TestWith(['?artist=Beyonc%C3%A9+%26+Jay-Z&title=Crazy%20in%20Love&album=B%27Day&label=Columbia&isrc=USSM10301234&duration=236&started_at=2026-12-27T12%3A00%3A00Z&type=song&category=Gold&play_id=p1&track_id=t1&key=secret'])]
    #[TestWith(['{"artist":"Beyoncé & Jay-Z","title":"Crazy in Love","album":"B\'Day","label":"Columbia","isrc":"USSM10301234","duration":236,"started_at":1798372800,"type":"Song","category":"Gold","play_id":"p1","track_id":"t1","key":"secret"}'])]
    public function it_reads_an_address_a_form_or_json(string $message): void
    {
        $report = $this->report($message);

        self::assertSame(['wxyz', 'web', ItemType::Song], [$report->station, $report->source, $report->type]);
        self::assertSame(['Beyoncé & Jay-Z', 'Crazy in Love', "B'Day"], [$report->artist, $report->title, $report->album]);
        self::assertSame(['Columbia', 'USSM10301234', 236.0, 'Gold'], [$report->label, $report->isrc, $report->duration, $report->category]);
        self::assertSame(['p1', 't1'], [$report->sourcePlayId, $report->sourceTrackId]);
        self::assertSame('2026-12-27 12:00:00', $report->startedAt?->format('Y-m-d H:i:s'));
        // A password in the address is not kept.
        self::assertStringContainsString('Crazy in Love', $report->payload ?? '');
        self::assertStringNotContainsString('secret', $report->payload ?? '');
    }

    #[Test]
    #[TestWith(['artist=Simon & Garfunkel&title=The Boxer', 'Simon & Garfunkel', 'The Boxer'])]
    #[TestWith(['artist=C&C Music Factory&title=A & B = C', 'C&C Music Factory', 'A & B = C'])]
    #[TestWith(['artist=Beyonc%E9&title=100%', 'Beyoncé', '100%'])]
    #[TestWith(['title=Santana - Smooth', 'Santana', 'Smooth'])]
    #[TestWith(['artist=&title=Santana - Smooth', 'Santana', 'Smooth'])]
    public function it_copes_with_text_that_was_not_encoded_well(string $message, string $artist, string $title): void
    {
        $report = $this->report($message);

        self::assertSame([$artist, $title], [$report->artist, $report->title]);
    }

    #[Test]
    #[TestWith(['duration=294.5', 294.5])]
    #[TestWith(['duration=294,5', 294.5])]
    #[TestWith(['duration=4:54', 294.0])]
    #[TestWith(['duration=01:04:54', 3894.0])]
    #[TestWith(['duration_ms=294500', 294.5])]
    #[TestWith(['duration=0', null])]
    #[TestWith(['duration=long', null])]
    public function it_reads_lengths(string $field, ?float $expected): void
    {
        self::assertSame($expected, $this->report("title=A&{$field}")->duration);
    }

    #[Test]
    #[TestWith(['1798372800', '12:00:00'])]
    #[TestWith(['1798372800500', '12:00:00'])]
    #[TestWith(['2026-12-27T13:00:00%2B01:00', '12:00:00'])]
    #[TestWith(['2026-12-27 06:00:00', '12:00:00'])]
    #[TestWith(['2026-12-27T06:00:00', '12:00:00'])]
    #[TestWith(['2026-02-31 25:00:00', null])]
    #[TestWith(['06:00:00', null])]
    #[TestWith(['tomorrow', null])]
    public function it_reads_times(string $time, ?string $expected): void
    {
        $reader = new WebRequestReader(timeZone: new DateTimeZone('America/Chicago'));

        self::assertSame($expected, $this->report("title=A&started_at={$time}", $reader)->startedAt?->format('H:i:s'));
    }

    #[Test]
    public function it_reads_what_rivendell_sends(): void
    {
        $reader = new WebRequestReader('rivendell', timeZone: new DateTimeZone('America/Chicago'));
        $report = $this->report('{"title":"Déjà Vu \\"Live\\" 100% & more","artist":"AC\/DC","album":"","isrc":"","duration":"225","started_at":"2026-12-27 06:00:00","category":"MUSIC","track_id":"10477"}', $reader);

        self::assertSame(['AC/DC', 'Déjà Vu "Live" 100% & more', null], [$report->artist, $report->title, $report->album]);
        self::assertSame([225.0, 'MUSIC', '10477', '12:00:00'], [$report->duration, $report->category, $report->sourceTrackId, $report->startedAt?->format('H:i:s')]);
    }

    #[Test]
    public function it_does_not_guess_a_time_zone(): void
    {
        self::assertNull($this->report('title=A&started_at=2026-12-27 06:00:00')->startedAt);
    }

    #[Test]
    public function it_passes_on_a_type_it_does_not_know_as_the_category(): void
    {
        $report = $this->report('title=A&type=4&track_id=0&play_id=' . str_repeat('x', 191));

        self::assertSame([ItemType::Unknown, '4'], [$report->type, $report->category]);
        self::assertSame([null, null], [$report->sourceTrackId, $report->sourcePlayId]);
    }

    #[Test]
    public function it_reads_fields_with_other_names(): void
    {
        $reader = new WebRequestReader('radiodj', ['title' => 'song', 'duration' => 'len']);
        $report = $this->report('song=Santana - Smooth&len=10&title=ignored', $reader);

        self::assertSame(['radiodj', 'Smooth', 10.0], [$report->source, $report->title, $report->duration]);
    }

    #[Test]
    #[TestWith(['artist=&title='])]
    #[TestWith(['{"title":null}'])]
    #[TestWith(['{"title":["A"]}'])]
    public function it_ignores_a_message_without_a_name(string $message): void
    {
        $update = new WebRequestReader()->read('wxyz', $message);

        self::assertNull($update->current);
        self::assertFalse($update->isOffAir);
    }

    #[Test]
    #[TestWith(['', 'The web request does not have a "title".'])]
    #[TestWith(['artist=Santana', 'The web request does not have a "title".'])]
    #[TestWith(['{"artist":"The "Best""}', 'The web request is not valid JSON: Syntax error.'])]
    public function it_refuses_a_message_it_cannot_read(string $message, string $error): void
    {
        $this->expectException(UnreadableMessageException::class);
        $this->expectExceptionMessageIs($error);

        new WebRequestReader()->read('wxyz', $message);
    }

    #[Test]
    public function it_refuses_a_field_that_does_not_exist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('There is no field named "name".');

        new WebRequestReader(fields: ['name' => 'title']);
    }

    #[Test]
    public function it_refuses_a_request_that_is_too_large(): void
    {
        $this->expectException(UnreadableMessageException::class);

        new WebRequestReader()->read('wxyz', 'title=' . str_repeat('a', 1_000_000));
    }

    #[Test]
    #[TestWith([' '])]
    #[TestWith(['too long'])]
    public function it_needs_a_name_for_the_source(string $source): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WebRequestReader($source === 'too long' ? str_repeat('a', 191) : $source);
    }

    private function report(string $message, WebRequestReader $reader = new WebRequestReader()): PlayReport
    {
        $report = $reader->read('wxyz', $message)->current;
        self::assertNotNull($report);

        return $report;
    }
}
