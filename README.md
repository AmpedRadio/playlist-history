Playlist History
================

Records what a radio station or stream plays, and keeps a playlist history with what is playing now.

> Early development: nothing is usable yet.

## Planned

- Receive plays from automation systems and streaming services
- Record them without duplicates, with ads and jingles kept apart from songs
- Correct entries by hand, and add missed songs
- Show what is playing now, recent songs, and searches by date or artist
- Export the history

Many sources only send text such as "Artist - Title". [Track Metadata](https://github.com/AmpedRadio/track-metadata) fills in what is missing, such as the ISRC, album, artwork and links. The original text is always kept.

## Requirements

- PHP 8.5+ with the `ctype` and `mbstring` extensions

## Development

```bash
composer install
composer check    # validate, formatting, strict static analysis and tests
composer format   # fix formatting
```

## Security

See [SECURITY.md](SECURITY.md) to report a problem privately.

## License

MIT. See [LICENSE](LICENSE).
