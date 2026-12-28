Playlist History
================

Records what a radio station or stream plays, and keeps a playlist history with what is playing now.

> Early development: settings and class names can still change before version 1.0.

It understands [Aiir, AzuraCast, Broadcast Radio, CloudRadio, Icecast, Infomaniak, laut.fm, LibreTime and Airtime, Radio.co, SHOUTcast, Triton and Zetta](docs/README.md), and [programs that can call a web address](docs/sources/web-request.md), such as Rivendell, RadioBOSS, RadioDJ, mAirList and PlayIt Live. It can also read the names inside [a stream](docs/sources/stream.md), and inside [HLS](docs/sources/hls.md). You can also pass it plays from anywhere else.

Many sources only send text such as "Artist - Title". [Track Metadata](https://github.com/AmpedRadio/track-metadata) splits and cleans it, and [Song Library](#albums-artwork-and-links) can fill in what is missing. The original text is always kept.

## Requirements

- PHP 8.5+ with the `ctype`, `curl`, `dom`, `mbstring` and `pdo` extensions
- SQLite, MySQL, MariaDB or PostgreSQL, unless you bring your own storage

## Installation

```bash
composer require ampedradio/playlist-history
```

## Usage

```php
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;

$storage = new SqlPlayStorage($pdo);
$history = new PlaylistHistory($storage);

// Once, in a migration
foreach ($storage->schema() as $statement) {
    $pdo->exec($statement);
}

$recorded = $history->record(new PlayReport(
    station: 'wxyz',
    source: 'icecast',
    title: 'Santana - Smooth',
));

$recorded->isNew; // False when this only extended the last play
$recorded->play;  // With the artist and title split

$history->nowPlaying('wxyz');
$history->recent('wxyz', limit: 10);
```

A report can say more, such as `artist`, `type`, `startedAt`, `duration`, `album`, `isrc` and the source's own IDs. The more it says, the better the history.

To show this on a station's website, follow [Put it on your website](docs/website.md). It comes with a working example.

### Receiving plays

`PlayReceiver` records what a service says, along with anything that was missed since the last time:

```php
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;

$receiver = new PlayReceiver($history);

// A service that sends a message when something changes
$receiver->receive(new AzuraCastReader()->read('wxyz', $requestBody));

// A service that has to be asked, about every 15 seconds
$receiver->poll('wxyz', new RadioCoSource('s7ee52dd88'));
```

[docs](docs/README.md) has a page for each source, with how to set it up, what its messages look like and what is read from them. To add your own, implement `MessageReaderInterface` or `SourceInterface`.

### What counts as a new play

Report as often as you like. A report with the same artist and title as the last play extends it, and fills in details that were missing. It is a new play when:

- the source gives it another `sourcePlayId`,
- it started more than `startTolerance` (60 seconds) later, by the source's own times, or
- nothing was heard about it for `quietAfter` (15 minutes), counted from its end when the length is known.

Several sources can report the same station. One that runs behind, as streams do, may still name the last song for up to `startTolerance` after the next one started.

Reports may be late. When you read a history list, set `isPast: true` and pass `startedAt`, and each play goes in its place. Record the newest item first. A past item without a usable start, such as one in the future, throws an `UnusableTimeException`. `PlayReceiver` does all of this for you, and skips such items.

### Several sources for one station

By default all sources count the same. When one is better, such as the studio's software, and another is a backup, say so:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    sourceRanking: ['rivendell', 'stream'],                // The best first
    stationSourceRankings: ['wxyz' => ['zetta', 'triton']], // Another one for some stations
));
```

- While the best source works, the others only fill in an album, label or ISRC that is missing. What they call an item, its times, its kind, and slogans that only they show, are not saved.
- When it goes silent, the next one takes over. That is `backupAfter` (2 minutes) after the last item should have ended. When the best source never says how long items are, and names each only once, it takes `quietAfter`.
- When it returns, or sends its history later, its names and times replace those of the backup. An item is taken for the same one when both started within `startTolerance`. Slogans that a backup saved in the middle of a song stay, and you can hide those.
- What you corrected or hid stays that way.

Use the names in `$play->source`. [This table](docs/README.md) has those of the sources in this package. Sources that are not in the list come last.

### Times

All times are saved and returned in UTC. `startIsEstimated` is true when the source did not say when an item started. `endIsEstimated` is true when the end was worked out from the next item or the length. Two plays never overlap: when an item starts before the reported end of the last one, that end is moved and marked as estimated. A silence is not counted as playing when the length is known, or when the item was named for a while. An item that was named only once, without a length, ends after `quietAfter` at the latest. Call `$history->stop('wxyz')` when a source says that it stopped. An item that a source keeps naming for `quietAfter` past its length, or for more than a day, is no longer playing.

To show and search by the station's own clock, set its time zone:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

$history = new PlaylistHistory($storage, new HistoryConfig(
    timeZone: new DateTimeZone('America/New_York'),
    stationTimeZones: ['wxyz' => new DateTimeZone('America/Chicago')],
));

$local = $history->localTime('wxyz');
$local->of($play->startedAt)->format('g:i A');

$day = $local->day('2026-12-27'); // Or days('2026-12-01', '2026-12-31')
$history->search(new PlayQuery('wxyz', from: $day->from, until: $day->until));
```

This also works on days when the clock changes, which have 23 or 25 hours.

### Titles with something extra

Titles are read as "Artist - Title". When a station adds its name or uses another order, say how it writes them:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    stationTitleFormats: [
        'deepdisco' => ['Deep Disco - {artist} - {title}'],
        'fm4' => ['{title} | FM4 Soundpark Sessions'],
        'rds' => ['Song*{title}*{artist}*{anything}'],
    ],
));
```

`{anything}` is left out. The first format that fits is used, and a title that fits none is read as usual. Without `{artist}`, the `{title}` part is still split when it is "Artist - Title". Call `$history->applyRules('deepdisco')` to use a new format for older plays too.

### Songs, ads, jingles and talk

Everything is saved with a type: song, ad, promo, jingle, talk, other or unknown. Only songs and unknown items are shown. Ask for more with `types`:

```php
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

$history->search(new PlayQuery('wxyz', types: ItemType::cases()));
```

`nowPlaying()` returns null during an ad.

Pass the source's own word for an item as `category`, and `TypeRules` works out the type:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Config\TypeRules;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    typeRules: new TypeRules(
        categories: ['GOLD' => ItemType::Song, 'K7' => ItemType::Ad],
        minimumSongLength: 30.0,
        titles: ['JINGLE -*' => ItemType::Jingle, '*wxyz.example*' => ItemType::Promo],
    ),
));
```

1. Your own `titles` come first, for streams that send slogans and jingles like songs. `*` stands for any text. Be precise: `JINGLE*` also fits "Jingle Bells".
2. Then your own `categories`.
3. Then the `type` in the report, if the source is clear about it.
4. Then the default categories, such as "commercial", "promo", "jingle" and "news".
5. Then the length. An item reported as shorter than `minimumSongLength`, 30 seconds by default, is `Other`. A song that was cut short is still a song.

Use `stationTypeRules` when stations need different rules. To find categories without a rule (leave out `from` for the whole history), and to sort the history again after changing the rules:

```php
$history->categories('wxyz', from: $lastMonth); // Each category, how often it was used, and its type
$history->applyRules('wxyz');                   // Corrected plays stay as they are
```

### Albums, artwork and links

[Song Library](https://github.com/AmpedRadio/song-library) looks every song up once, and remembers it for all of your stations. It is optional:

```bash
composer require ampedradio/song-library
```

```php
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\TrackMetadata\TrackProfiler;

$library = new SongLibrary(new SqlSongStorage($pdo), new TrackMetadataFinder(new TrackProfiler()));
$history = new PlaylistHistory($storage, songs: $library);

// In the background, such as every minute
$library->lookUpDue();

foreach ($history->details($history->recent('wxyz')) as $details) {
    $details->artist;
    $details->title;
    $details->album;
    $details->artwork;
    $details->links;
    $details->play->startedAt;
}
```

Recording never waits for a lookup. A new song is shown with the names from the source, and the rest appears once it is found. Songs that were played before are complete right away.

- To fix a song everywhere, use `$library->correct($play->songId, ...)`.
- To fix a single play, use `$history->correct($play->id, ...)`. Its own names are then always shown.
- To link plays from before you had a library, call `$history->linkSongs('wxyz')` once.

`search()` finds a play by its own names and by those in the library, so a song that you correct there is found under its new name right away. When more than 500 songs have the same words, the newest 500 are found that way.

### Searching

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

### CSV files

```php
use AmpedRadio\PlaylistHistory\Export\CsvExport;

$file = fopen('december.csv', 'w') ?: throw new RuntimeException('The file could not be opened.');
new CsvExport($history)->write('wxyz', '2026-12-01', '2026-12-31', $file);
fclose($file);
```

The days and times are those of the station's [time zone](#times). Like everywhere else, only songs and unknown items are included, unless you pass `types: ItemType::cases()`. Use `php://output` to send the file to a browser.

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

### Corrections

```php
use AmpedRadio\PlaylistHistory\Play\ItemType;

$history->correct($id, artist: 'Santana', type: ItemType::Song);
$history->hide($id);
$history->restore($id);
```

Sources cannot change the details of a corrected play. `originalArtist` and `originalTitle` always have what the source sent. `$history->find($id)` gives you one play, also when it is hidden.

### Original messages

Pass the whole message as `payload` to be able to read it again later. Messages of more than 250,000 bytes are not kept. Call `$history->cleanUp()` once a day to remove those older than `payloadDays`, which is 30 by default.

### Your own transactions

When your app has its own transaction open, the history joins it, and is kept or undone together with your work.

MariaDB may then throw a `StorageException` when another process saved something in between. Start your transaction again.

### Your own storage

Implement `PlayStorageInterface`, and extend `PlayStorageTestCase` in your tests to check it. `MemoryPlayStorage` keeps plays only while PHP runs, which is useful in tests.

## Development

```bash
composer install
composer check    # validate, formatting, strict static analysis and tests
composer format   # fix formatting
```

The MySQL, MariaDB and PostgreSQL tests are skipped unless `TEST_MYSQL_DSN` and `TEST_PGSQL_DSN` are set. GitHub always runs them.

## Security

See [SECURITY.md](SECURITY.md) to report a problem privately, and for advice on using the package safely.

## License

MIT. See [LICENSE](LICENSE).
