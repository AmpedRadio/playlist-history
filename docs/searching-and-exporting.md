# Searching and exporting

## Searching

```php
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

$page = $history->search(new PlayQuery('wxyz', from: $monday, until: $tuesday, text: 'santana'));
$next = $history->search(new PlayQuery('wxyz', from: $monday, until: $tuesday, text: 'santana', olderThan: $page->next));
```

To leave out songs that were skipped after a few seconds, set `minimumPlayTime`:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(minimumPlayTime: 20.0));
$history->search(new PlayQuery('wxyz', minimumPlayTime: 0.0)); // Still shows them all
```

They are saved like any other play, and `nowPlaying()` shows them while they last. Ads, jingles and talk are never left out for being short.

## CSV files

```php
use AmpedRadio\PlaylistHistory\Export\CsvExport;

$file = fopen('december.csv', 'w') ?: throw new RuntimeException('The file could not be opened.');
new CsvExport($history)->write('wxyz', '2026-12-01', '2026-12-31', $file);
fclose($file);
```

The days and times are those of the station's [time zone](times.md). Like everywhere else, only songs and unknown items are included, unless you pass `types: ItemType::cases()`. Use `php://output` to send the file to a browser.

Choose the columns, their headings and more with `CsvFormat`:

```php
use AmpedRadio\PlaylistHistory\Export\CsvColumn;
use AmpedRadio\PlaylistHistory\Export\CsvFormat;

new CsvExport($history, new CsvFormat(
    columns: [CsvColumn::Date, CsvColumn::Start, 'Performer' => CsvColumn::Artist, CsvColumn::Title],
    separator: ';', // For Excel in countries that write "1,5"
));
```

Names come from outside, and a spreadsheet would run one that starts with "=" as a formula. Those get a `'` in front, and so do harmless ones such as "+44". The same goes for a sign after a comma or semicolon, where another spreadsheet may start a new cell. Turn that off with `escapesFormulas: false` when only other software reads the file.
