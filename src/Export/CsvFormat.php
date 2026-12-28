<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Export;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;

/**
 * How a CSV file looks. The defaults open well in Excel, Numbers and Google Sheets.
 */
final readonly class CsvFormat
{
    public const array DEFAULT_COLUMNS = [
        CsvColumn::Date, CsvColumn::Start, CsvColumn::End, CsvColumn::Played, CsvColumn::Artist, CsvColumn::Title, CsvColumn::Album,
        CsvColumn::Label, CsvColumn::Isrc, CsvColumn::Type,
    ];

    /**
     * @param array<CsvColumn> $columns In order. Use a text as the key for a heading of your own, such as `['Interpret' => CsvColumn::Artist]`.
     * @param string $separator Excel expects ";" in countries that write "1,5".
     * @param string $dateFormat For PHP's `date()`.
     * @param string $timeFormat For PHP's `date()`.
     * @param bool $hasByteOrderMark Without this, Excel shows "BeyoncÃ©". Turn it off for software that trips over it.
     * @param bool $escapesFormulas A song title such as "=1+1" is a formula to a spreadsheet, and a harmful one can send your data away. This puts a "'" in front of such texts, also after a character that can separate cells. Only turn it off when the file is never opened in a spreadsheet.
     *
     * @throws InvalidArgumentException when there are no columns, or the separator cannot be one
     */
    public function __construct(
        public array $columns = self::DEFAULT_COLUMNS,
        public string $separator = ',',
        public string $dateFormat = 'Y-m-d',
        public string $timeFormat = 'H:i:s',
        public bool $hasByteOrderMark = true,
        public bool $escapesFormulas = true,
    ) {
        if ($columns === []) {
            throw new InvalidArgumentException('A CSV file needs at least one column.');
        }

        if (! in_array($separator, [',', ';', "\t", '|'], true)) {
            throw new InvalidArgumentException('The separator must be a comma, a semicolon, a tab or "|".');
        }
    }
}
