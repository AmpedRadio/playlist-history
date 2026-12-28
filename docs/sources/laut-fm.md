# laut.fm

[laut.fm](https://laut.fm/) hosts web radio stations, mostly from Germany.

## How plays arrive

You ask. No key is needed:

```
GET https://api.laut.fm/station/{name}/last_songs
```

```php
use AmpedRadio\PlaylistHistory\Source\LautFmSource;

$receiver->poll('wxyz', new LautFmSource('eins'));
```

`{name}` is the last part of the station's address, such as `eins` for `https://laut.fm/eins`.

laut.fm does not publish how often you may ask. Every 15 seconds is a good choice. Answers are kept until the item should be over, so in a live show a new item can show up later than it started. Its start time is still right.

## Message

A list of the last 10 items, shortened to what matters here. The first is the current one:

```json
[
  {
    "id": 20510400,
    "type": "song",
    "title": "Smooth",
    "album": "Supernatural",
    "length": 294,
    "genre": "Rock",
    "releaseyear": 1999,
    "artist": {"name": "Santana"},
    "started_at": "2026-12-28 13:00:00 +0100",
    "ends_at": "2026-12-28 13:04:50 +0100"
  }
]
```

In a live show, it looks like this:

```json
{
  "id": 12,
  "title": "Smooth",
  "started_at": "2026-12-28 13:00:00 +0100",
  "ends_at": "2026-12-28 13:01:00 +0100",
  "artist": {"name": "Santana"},
  "live": true,
  "type": "song"
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `title` | `title` | Required. Live shows also send slogans, with an empty title and the text as the artist. Those are left out |
| `artist.name` | `artist` | |
| `album` | `album` | |
| `length` | `duration` | Seconds |
| `started_at` | `startedAt` | With a time zone. A past item without one is left out |
| `ends_at` | `endedAt` | Only for past items. For the current one it is a plan, or a minute after the start in a live show |
| `type` | `category` | Not in a live show, where everything is a `song` |
| `id` | `sourceTrackId` | Not in a live show, where everything has the same one |

Not read: `genre`, `releaseyear` and what laut.de knows about the artist. The genre and year are in the `payload` of the current item.

## Good to know

- There is no label or ISRC.
- For a station that does not exist, the answer is empty. You then get an `UnreadableMessageException`.

## Official documentation

- [laut.fm API](https://docs.api.laut.fm/), in German. It does not mention `live`

Checked on December 28, 2026, with four real stations, two of them live.
