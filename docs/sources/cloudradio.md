# CloudRadio

[CloudRadio](https://www.cloudrad.io/) is a hosted service for web radio stations.

## How plays arrive

You ask. No key is needed:

```
GET https://public.cloudrad.io/{station}/status
```

```php
use AmpedRadio\PlaylistHistory\Source\CloudRadioSource;

$receiver->poll('wxyz', new CloudRadioSource('f6844eec'));
```

The station finds the whole address on its "Widgets & Links" page. `{station}` is the part before `/status`. This only works for CloudRadio One, and not for stations with their own SHOUTcast or Icecast server. Use [SHOUTcast](shoutcast.md) or [Icecast](icecast.md) for those.

CloudRadio asks you to wait at least 10 seconds before you ask again. Every 15 seconds is a good choice.

## Message

Shortened to what matters here:

```json
{
  "status": "online",
  "source": {"type": "automated", "collaborator": null, "relay": null},
  "current_track": {
    "title": "Smooth - Santana",
    "start_time": "2026-12-28T12:00:00.650Z",
    "artwork_url": "https://images.example.com/1.webp"
  },
  "history": [{"title": "Santana - Smooth"}, {"title": "Dido - Thank You"}]
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `status` | Off air when it is `offline` | Required |
| `current_track.title` | `title` and `artist` | One text, with the title first |
| `current_track.start_time` | `startedAt` | ISO 8601 with a time zone. Ignored without one |
| `history[0].title` | To split the title in the right place | The same item, with the artist first |

Not read: the rest of `history`, because it has no times, and `source`, `listeners` and the artwork. The whole message is kept as the play's `payload`, so they can still be read later.

## Good to know

- There is no length, album, ISRC or kind of item. Ads and jingles are saved as unknown, and shown, until you add them to the `titles` of `TypeRules`.
- Items that start and end between two questions are missed.
- When an artist or title has " - " in it, and the history is not there or is behind, the text after the last " - " is the artist.

## Official documentation

- [Station status API](https://www.cloudrad.io/help/station-status-api)

Checked on December 28, 2026, with a real station.
