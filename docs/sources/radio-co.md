# Radio.co

[Radio.co](https://radio.co/) is a hosted service for web radio stations.

## How plays arrive

You ask. No key is needed:

```
GET https://public.radio.co/stations/{station}/status
GET https://public.radio.co/stations/{station}/history
```

```php
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;

$receiver->poll('wxyz', new RadioCoSource('s7ee52dd88'));
```

`{station}` is the station's ID at Radio.co. It starts with "s", and is in the address of the station's stream.

Radio.co does not publish how often you may ask. Its answers may be kept for up to 10 seconds, so asking more often than that is of no use. Every 15 seconds is a good choice. The history is only asked for when a new item starts.

## Messages

`/status`, shortened to what matters here:

```json
{
  "status": "online",
  "source": {"type": "automated", "collaborator": null, "relay": null},
  "current_track": {
    "title": "Santana - Smooth",
    "start_time": "2026-12-27T12:00:00+00:00",
    "artwork_url": "https://images.example.com/100x100.jpg",
    "artwork_url_large": "https://images.example.com/600x600.jpg"
  },
  "history": [{"title": "Santana - Smooth"}, {"title": "Dido - Thank You"}]
}
```

`/history`, with at most 20 items. The first is the current one:

```json
{
  "tracks": [
    {"title": "Santana - Smooth", "start_time": "2026-12-27T12:00:00+00:00", "artwork_url": "https://images.example.com/1.jpg"},
    {"title": "Dido - Thank You", "start_time": "2026-12-27T11:55:45+00:00", "artwork_url": "https://images.example.com/2.jpg"}
  ]
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `status` | Off air when it is `offline` | Required |
| `current_track.title` | `artist` and `title` | One text, split at " - " |
| `current_track.start_time` | `startedAt` | ISO 8601 with a time zone. Ignored without one |
| `tracks[].title`, `tracks[].start_time` | Plays that were missed | From `/history` |

Not read: `history` in `/status`, because it has no times, and `source`, `collaborators`, `relays` and the artwork. The whole status message is kept as the play's `payload`, so they can still be read later.

## Good to know

- There is no length, album, ISRC or kind of item. Ads and jingles are saved as unknown, and shown, until you add them to the `titles` of `TypeRules`.
- The artwork can be the station's logo when Radio.co does not know the song.
- A station's feed can get stuck on one item while the stream goes on. That item stops being "now playing" after a day.

## Official documentation

- [OpenAPI file of the public API](https://developers-84608658bd058c817.radio.co/openapi/public/public.v1.yaml)
- [Player API](https://radio.co/api), which only covers a player for web pages

Checked on December 27, 2026, with a real station.
