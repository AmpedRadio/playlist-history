# Infomaniak

[Infomaniak](https://www.infomaniak.com/en/multimedia/streaming-radio) hosts streams, many of them for stations in Switzerland and France.

## How plays arrive

You ask. No key is needed:

```
GET https://inspector.media.infomaniak.com/1/{station}/metadata
```

```php
use AmpedRadio\PlaylistHistory\Source\InfomaniakSource;

$receiver->poll('wxyz', new InfomaniakSource(8220));
```

`{station}` is the number after `station` in the address of the station's page in the Infomaniak Manager. It is not the number after `pack`.

The documentation has another address, `https://metadata.infomaniak.com/api/radio/{station}/metadata`, which sends everyone on to this one.

Infomaniak does not publish how often you may ask. Every 15 seconds is a good choice.

## Message

A list of the last 100 items. The last is the current one:

```json
{
  "status": "success",
  "data": [
    {"duration": 250, "date": 1798458945, "microtime": 1798458945.068008, "title": "Dido - Thank You", "cover": null},
    {"duration": 5, "date": 1798459195, "microtime": 1798459195.883897, "title": " -", "cover": null},
    {"duration": 0, "date": 1798459200, "microtime": 1798459200.069428, "title": "Santana - Smooth", "cover": null}
  ]
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `title` | `artist` and `title` | Required. One text, split at " - " |
| `date` | `startedAt` | Seconds since 1970. A past item without one is left out |
| `duration` | `endedAt` | How many seconds an item was on air. Only for past items |

Not read: `microtime`, which is the same time as `date`, and `cover`, which is always empty.

## Good to know

- Some stations write "Smooth - Santana", although the documentation says otherwise. Set `stationTitleFormats: ['wxyz' => ['{title} - {artist}']]` in `HistoryConfig` for those.
- Jingles and ads often have no name, and are sent as " -". Those are not saved, but the song before them ends on time.
- There is no album, ISRC or kind of item, and the length of a song is not known.
- For a station that does not exist, the list is empty, and nothing is saved.

## Official documentation

- [Display metadata and album covers in a custom audio player](https://www.infomaniak.com/en/support/faq/2912/streaming-radio-display-metadata-and-album-covers-in-a-custom-audio-player)

Checked on December 28, 2026, with two real stations.
