Playlist History
================

Records what a radio station or stream plays, and keeps a playlist history with what is playing now.

> Early development: settings and class names can still change before version 1.0.

- Works with [16 kinds of sources](docs/README.md), such as AzuraCast, Radio.co, Triton, Rivendell and plain streams.
- Splits and cleans titles such as "Artist - Title", and always keeps the original text.
- Tells songs from ads, jingles and talk.
- Adds albums, artwork and links with [Song Library](docs/albums-and-artwork.md), if you want them.

## Requirements

- PHP 8.5+ with the `ctype`, `curl`, `dom`, `mbstring` and `pdo` extensions
- SQLite, MySQL, MariaDB or PostgreSQL, or [your own storage](docs/storage.md#your-own-storage)

## Installation

```bash
composer require ampedradio/playlist-history
```

Then [create the tables](docs/storage.md#tables).

## Usage

```php
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;

$history = new PlaylistHistory(new SqlPlayStorage($pdo));

// In the background, about every 15 seconds
new PlayReceiver($history)->poll('wxyz', new RadioCoSource('s7ee52dd88'));

// On your website
$history->nowPlaying('wxyz')?->title;
$history->recent('wxyz', limit: 10);
```

## Documentation

- [Put it on your website](docs/website.md)
- [Sources](docs/README.md): how to connect each service, program or stream
- [Recording plays](docs/recording-plays.md): what counts as a new play, and backup sources
- [Titles and types](docs/titles-and-types.md): unusual titles, ads, jingles and talk
- [Albums, artwork and links](docs/albums-and-artwork.md)
- [Times](docs/times.md): time zones and estimated times
- [Searching and exporting](docs/searching-and-exporting.md)
- [Correcting plays](docs/correcting-plays.md)
- [Storage](docs/storage.md)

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
