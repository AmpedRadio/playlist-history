# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [0.3.2] - 2026-12-28

### Changed

- The website guide now has three small classes for your own app, instead of a separate example site.
- The README is shorter. Its details have their own pages in `docs`.

### Removed

- The example site in `examples/website`.

## [0.3.1] - 2026-12-28

### Added

- A guide and a working example that put the current song and the songs of each day on a website.

## [0.3.0] - 2026-12-28

### Added

- Ask Aiir, Broadcast Radio, CloudRadio, Infomaniak and laut.fm what a station plays. Each has a page about its messages.

## [0.2.0] - 2026-12-28

### Changed

- A search also finds plays by the names that Song Library has for their song, such as those that were corrected there.
- **Breaking:** the `search()` of your own `PlayStorageInterface` has to use the `songIds` of a `PlayQuery`. `PlayStorageTestCase` checks this.
- Song Library 0.3 is needed, when you use it.

## [0.1.0] - 2026-12-28

The first release. Settings and class names can still change before 1.0.

### Added

- Record what a station plays. The same item reported again extends the last play instead of adding another, also when several processes or sources report it at once.
- Show what is playing now and the newest songs, and search by date, type, artist or title.
- Save ads, promos, jingles and talk too, and leave them out of what is shown by default.
- Tell songs from other items by title or category, with rules you can change per station, or by a length that is too short for a song. Changed rules can be applied to the whole history.
- Read titles that are not "Artist - Title", such as those that start with the name of the channel, in a format you set per station.
- Receive plays from programs that can call a web address, with the settings for Rivendell, RadioBOSS, RadioDJ, mAirList, PlayIt Live, PlayoutONE, MegaSeg, Radiologik DJ and ProppFrexx ONAIR.
- Read what is playing from inside a stream, when there is no better source.
- Receive plays from Zetta and AzuraCast, which send them, and from LibreTime, Airtime, Radio.co, Triton, Icecast, SHOUTcast and AzuraCast by asking. Each has a page about its messages. Items that were missed are added when the source has a history.
- Link every play to its song in [Song Library](https://github.com/AmpedRadio/song-library), when you use it, and show the album, artwork and links it found. A song that is corrected there is right in the whole history.
- Work out when an item ended, and mark every time that is estimated.
- Rank the sources of a station. A backup then only fills in details, takes over when the best source goes silent, and is replaced when that returns.
- Show times and search by day in the station's own time zone.
- Export the history to a CSV file for spreadsheets, with the columns you choose.
- Leave songs that were skipped after a few seconds out of lists and files.
- Read the names inside HLS streams: in the playlist, in its date ranges, or in the sound.
- Put late reports and history lists in the right place.
- Correct, hide and restore plays by hand. What the source sent is always kept.
- Limit the time, size and memory that anything from outside can take.
- Keep the history in SQLite, MySQL, MariaDB or PostgreSQL, or in a storage of your own.

[0.3.2]: https://github.com/AmpedRadio/playlist-history/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/AmpedRadio/playlist-history/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/AmpedRadio/playlist-history/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/AmpedRadio/playlist-history/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/AmpedRadio/playlist-history/releases/tag/v0.1.0
