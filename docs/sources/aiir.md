# Aiir

[Aiir](https://aiir.com/) hosts streams and websites for stations, many of them in the UK.

## How plays arrive

You ask. No key is needed:

```
GET https://streaming-api.aiir.com/mounts/metadata/history/{mountpoint}?limit=100
```

```php
use AmpedRadio\PlaylistHistory\Source\AiirSource;

$receiver->poll('wxyz', new AiirSource('abcdefghijkvv'));
```

`{mountpoint}` is the 13 letters and digits in the address of the station's stream.

Aiir does not publish how often you may ask. Every 15 seconds is a good choice. The history is only asked for when a new item starts.

## Message

The newest item comes first:

```json
[
  {"title": "Santana - Smooth", "listeners": 110, "timestamp": 1798459200500},
  {"title": "Dido - Thank You", "artist": "Dido", "listeners": 108, "timestamp": 1798458945000}
]
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `title` | `artist` and `title` | Required. One text, split at " - " |
| `artist` | `artist` | Only some stations send it. It is then taken out of the title |
| `timestamp` | `startedAt` | Milliseconds since 1970. A past item without one is left out |

Not read or kept: `listeners`.

## Good to know

- Some stations write "Smooth - Santana". Set `stationTitleFormats: ['wxyz' => ['{title} - {artist}']]` in `HistoryConfig` for those.
- There is no length, album, ISRC or kind of item. Ads and jingles are saved as unknown, and shown, until you add them to the `titles` of `TypeRules`.
- For a mountpoint that does not exist, the list is empty, and nothing is saved.

## Official documentation

- [Stream metadata via API](https://support.aiir.com/article/1380-stream-metadata-via-api). It does not mention `artist`

Checked on December 28, 2026, with two real stations.
