Playlist History
================

Records what a radio station or stream plays, and keeps a playlist history with what is playing now.

> Early development: there is no release yet, and settings and class names can still change.

It records plays you pass to it. Receiving them from automation systems and streaming services, a song library and exports are planned.

Many sources only send text such as "Artist - Title". [Track Metadata](https://github.com/AmpedRadio/track-metadata) splits and cleans it, and will later fill in what is missing, such as the album, artwork and links. The original text is always kept.

## Requirements

- PHP 8.5+ with the `ctype`, `mbstring` and `pdo` extensions
- SQLite, MySQL, MariaDB or PostgreSQL, unless you bring your own storage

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

### What counts as a new play

Report as often as you like. A report with the same artist and title as the last play extends it, and fills in details that were missing. It is a new play when:

- the source gives it another `sourcePlayId`,
- it started more than `startTolerance` (60 seconds) later, by the source's own times, or
- nothing was heard about it for `quietAfter` (15 minutes), counted from its end when the length is known.

Several sources can report the same station. One that runs behind, as streams do, may still name the last song for up to `startTolerance` after the next one started.

Reports may be late. When you read a history list, set `isPast: true` and pass `startedAt`, and each play goes in its place.

### Times

All times are in UTC. `startIsEstimated` is true when the source did not say when an item started. `endIsEstimated` is true when the end was worked out from the next item or the length. Call `$history->stop('wxyz')` when a source says that it stopped.

### Ads, jingles and talk

Everything is saved, but only songs and unknown items are shown. Ask for more with `types`:

```php
$history->search(new PlayQuery('wxyz', types: ItemType::cases()));
```

`nowPlaying()` returns null during an ad.

### Searching

```php
$page = $history->search(new PlayQuery('wxyz', from: $monday, until: $tuesday, text: 'santana'));
$next = $history->search(new PlayQuery('wxyz', from: $monday, until: $tuesday, text: 'santana', olderThan: $page->next));
```

### Corrections

```php
$history->correct($id, artist: 'Santana', type: ItemType::Song);
$history->hide($id);
$history->restore($id);
```

Sources cannot change the details of a corrected play. `originalArtist` and `originalTitle` never change.

### Original messages

Pass the whole message as `payload` to be able to read it again later. Call `$history->cleanUp()` once a day to remove those older than `payloadDays`, which is 30 by default.

### Your own storage

Implement `PlayStorageInterface`, and extend `PlayStorageTestCase` in your tests to check it. `MemoryPlayStorage` keeps plays only while PHP runs, which is useful in tests.

## Development

```bash
composer install
composer check    # validate, formatting, strict static analysis and tests
composer format   # fix formatting
```

The MySQL and PostgreSQL tests are skipped unless `TEST_MYSQL_DSN` and `TEST_PGSQL_DSN` are set. GitHub always runs them.

## Security

See [SECURITY.md](SECURITY.md) to report a problem privately, and for advice on using the package safely.

## License

MIT. See [LICENSE](LICENSE).
