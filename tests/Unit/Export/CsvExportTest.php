<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Export;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\ExportException;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Export\CsvColumn;
use AmpedRadio\PlaylistHistory\Export\CsvExport;
use AmpedRadio\PlaylistHistory\Export\CsvFormat;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Tests\CountingPlayStorage;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class CsvExportTest extends TestCase
{
    private PlaylistHistory $history;

    #[Override]
    protected function setUp(): void
    {
        $config = new HistoryConfig(timeZone: new DateTimeZone('America/Chicago'));
        $this->history = new PlaylistHistory(new MemoryPlayStorage(), $config, $this->clock());
    }

    #[Test]
    public function it_writes_the_days_of_the_station(): void
    {
        $this->play('2026-12-26 05:59:59', 'Too - Early');
        $this->play('2026-12-26 06:00:00', 'Beyoncé - Halo', album: 'I Am…', duration: 261.0);
        $this->play('2026-12-26 06:04:21', 'Buy a car', type: ItemType::Ad, duration: 30.0);
        $this->play('2026-12-26 06:04:51', 'Santana - Smooth, "Live"', duration: 107_709.0, isrc: 'USAR19900033');
        $this->play('2026-12-27 12:00:00', 'Dido - Thank You', duration: 64_800.0);
        $this->play('2026-12-28 06:00:00', 'Too - Late');

        self::assertSame(implode("\r\n", [
            "\u{FEFF}Date,Start,End,Played,Artist,Title,Album,Label,ISRC,Type",
            '2026-12-26,00:00:00,00:04:21,0:04:21,Beyoncé,Halo,"I Am…",,,unknown',
            '2026-12-26,00:04:51,06:00:00,29:55:09,Santana,"Smooth, ""Live""",,,USAR19900033,unknown',
            '2026-12-27,06:00:00,00:00:00,18:00:00,Dido,"Thank You",,,,unknown',
            '',
        ]), $this->export('2026-12-26', '2026-12-27'));
    }

    #[Test]
    public function it_leaves_the_end_empty_while_an_item_is_playing(): void
    {
        $this->play('2026-12-27 12:00:00', 'Santana - Smooth');

        self::assertStringContainsString("2026-12-27,06:00:00,,,Santana,Smooth,,,,unknown\r\n", $this->export('2026-12-27', '2026-12-27'));
    }

    #[Test]
    public function it_uses_the_columns_you_ask_for(): void
    {
        $this->play('2026-12-27 12:00:00', 'Santana - Smooth', duration: 294.5, category: 'Gold');
        $format = new CsvFormat(['Interpret' => CsvColumn::Artist, CsvColumn::Length, CsvColumn::Category, CsvColumn::Source, CsvColumn::StartUtc, CsvColumn::OriginalTitle], ';', hasByteOrderMark: false);

        self::assertSame(
            "Interpret;Length;Category;Source;\"Start (UTC)\";\"Original title\"\r\nSantana;0:04:55;Gold;test;2026-12-27T12:00:00Z;\"Santana - Smooth\"\r\n",
            $this->export('2026-12-27', '2026-12-27', $format),
        );
    }

    #[Test]
    #[TestWith(['=HYPERLINK("https://evil.example","x")', true, "'=HYPERLINK(\"https://evil.example\",\"x\")"])]
    #[TestWith(['+44', true, "'+44"])]
    #[TestWith(['-M-', true, "'-M-"])]
    #[TestWith(['@home', true, "'@home"])]
    #[TestWith(['1+1=2', true, '1+1=2'])]
    #[TestWith(["A;\u{200D}=1", true, "A;\u{200D}'=1"])]
    #[TestWith(['A;=1+1', true, "A;'=1+1"])]
    #[TestWith(['A;"=1+1"', true, "A;\"'=1+1\""])]
    #[TestWith(['A, -1|@B', true, "A, '-1|'@B"])]
    #[TestWith(['＝1+1', true, "'＝1+1"])]
    #[TestWith(['Rock, Paper; Scissors', true, 'Rock, Paper; Scissors'])]
    #[TestWith(['=1+1', false, '=1+1'])]
    public function it_makes_formulas_harmless(string $title, bool $escapesFormulas, string $expected): void
    {
        $this->play('2026-12-27 12:00:00', $title, album: $title);
        $csv = $this->export('2026-12-27', '2026-12-27', new CsvFormat([CsvColumn::Title, CsvColumn::Album], hasByteOrderMark: false, escapesFormulas: $escapesFormulas));

        self::assertSame([$expected, $expected], str_getcsv(explode("\r\n", $csv)[1], escape: ''));
    }

    #[Test]
    public function it_writes_more_than_one_page_a_day_in_order(): void
    {
        $start = new DateTimeImmutable('2026-12-27 06:00:00 UTC');

        for ($number = 0; $number < 1_100; $number++) {
            $this->play($start->modify("+{$number} minutes")->format('Y-m-d H:i:s'), "Artist - Song {$number}");
        }

        $lines = explode("\r\n", $this->export('2026-12-27', '2026-12-28', new CsvFormat([CsvColumn::Title], hasByteOrderMark: false)));

        self::assertCount(1_102, $lines);
        self::assertSame(['Title', '"Song 0"', '"Song 1"', '"Song 1099"', ''], [$lines[0], $lines[1], $lines[2], $lines[1_100], $lines[1_101]]);
    }

    #[Test]
    public function it_counts_what_it_wrote_and_leaves_out_hidden_plays(): void
    {
        $this->play('2026-12-27 12:00:00', 'A - One');
        $id = $this->play('2026-12-27 12:04:00', 'B - Two');
        $this->play('2026-12-27 12:08:00', 'Ad', type: ItemType::Ad);
        $this->history->hide($id);
        $file = $this->file();

        self::assertSame(2, new CsvExport($this->history)->write('wxyz', '2026-12-27', '2026-12-27', $file, ItemType::cases()));
        self::assertSame(0, new CsvExport($this->history)->write('other', '2026-12-27', '2026-12-27', $file));
        // It is still open.
        self::assertNotFalse(fwrite($file, 'x'));
    }

    #[Test]
    public function it_reports_a_file_that_cannot_be_written(): void
    {
        $file = fopen(__FILE__, 'r');
        self::assertNotFalse($file);

        $this->expectException(ExportException::class);

        new CsvExport($this->history)->write('wxyz', '2026-12-27', '2026-12-27', $file);
    }

    /**
     * @param array<CsvColumn> $columns
     */
    #[Test]
    #[TestWith([[], ','])]
    #[TestWith([[CsvColumn::Title], '--'])]
    #[TestWith([[CsvColumn::Title], '"'])]
    public function it_refuses_a_format_that_makes_no_sense(array $columns, string $separator): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CsvFormat($columns, $separator);
    }

    #[Test]
    public function it_skips_years_without_plays(): void
    {
        $storage = new CountingPlayStorage();
        $this->history = new PlaylistHistory($storage, clock: $this->clock());
        $this->play('1990-01-01 12:00:00', 'A - One');
        $this->play('2026-12-27 12:00:00', 'B - Two', type: ItemType::Ad);
        $this->play('2026-12-28 12:00:00', 'C - Three');
        $storage->searches = 0;
        $csv = $this->export('1980-01-01', '2030-12-31', new CsvFormat([CsvColumn::Date, CsvColumn::Title], hasByteOrderMark: false));

        self::assertSame("Date,Title\r\n1990-01-01,One\r\n2026-12-28,Three\r\n", $csv);
        self::assertLessThan(10, $storage->searches);
    }

    #[Test]
    public function it_refuses_a_file_that_is_not_open(): void
    {
        $file = $this->file();
        fclose($file);
        $this->expectException(InvalidArgumentException::class);

        new CsvExport($this->history)->write('wxyz', '2026-12-27', '2026-12-27', $file);
    }

    private function clock(): ClockInterface
    {
        return new class implements ClockInterface {
            #[Override]
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-31 00:00:00 UTC');
            }
        };
    }

    private function play(
        string $startedAt,
        string $title,
        ItemType $type = ItemType::Unknown,
        ?string $album = null,
        ?float $duration = null,
        ?string $isrc = null,
        ?string $category = null,
    ): string {
        return $this->history->record(new PlayReport(
            station: 'wxyz',
            source: 'test',
            title: $title,
            type: $type,
            startedAt: new DateTimeImmutable("{$startedAt} UTC"),
            duration: $duration,
            album: $album,
            isrc: $isrc,
            category: $category,
            isPast: true,
        ))->play->id;
    }

    private function export(string $first, string $last, CsvFormat $format = new CsvFormat()): string
    {
        $file = $this->file();
        new CsvExport($this->history, $format)->write('wxyz', $first, $last, $file);
        rewind($file);

        return (string) stream_get_contents($file);
    }

    /**
     * @return resource
     */
    private function file(): mixed
    {
        $file = fopen('php://memory', 'w+');
        self::assertNotFalse($file);

        return $file;
    }
}
