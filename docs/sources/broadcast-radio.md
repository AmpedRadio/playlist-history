# Broadcast Radio

[Broadcast Radio](https://www.broadcastradio.com/) makes the Myriad playout software, and hosts streams and websites for stations.

## How plays arrive

You ask. No key is needed:

```
GET https://api.broadcast.radio/api/nowplaying/{station}
```

```php
use AmpedRadio\PlaylistHistory\Source\BroadcastRadioSource;

$receiver->poll('wxyz', new BroadcastRadioSource(8));
```

`{station}` is the number in the address of the station's page at broadcast.radio.

Broadcast Radio does not publish how often you may ask. Every 15 seconds is a good choice.

## Message

Shortened to what matters here. The last few items come along, 5 to 9 of them:

```json
{
  "success": true,
  "body": {
    "now_playing": {
      "stationId": 8,
      "title": "Smooth",
      "artist": "Santana",
      "artworkUrl": "/api/image/1.png",
      "mediaItemId": "5303",
      "mediaItemType": 7,
      "startDate": "2026-12-28T12:00:00.000Z"
    },
    "schedule": [],
    "recently_played": [
      {"stationId": 8, "title": "Thank You", "artist": "Dido", "mediaItemType": 7, "startDate": "2026-12-28T11:55:45.000Z"}
    ]
  }
}
```

## Fields

These are in `now_playing` and in every item of `recently_played`:

| Field | Used as | Notes |
|---|---|---|
| `title` | `title` | Required |
| `artist` | `artist` | |
| `startDate` | `startedAt` | ISO 8601 with a time zone. A past item without one is left out |
| `default` | Off air when it is `true` | The title is then the station's own text, such as its slogan |

Not read:

- `mediaItemType`, because jingles have the same number as songs
- `mediaItemId`, because different songs have the same one
- The artwork and the schedule

The current item is kept as its `payload`, without the schedule.

## Good to know

- There is no length, album or ISRC. The end of an item is worked out from the start of the next one.
- There is no kind of item. Ads and jingles are saved as unknown, and shown, until you add them to the `titles` of `TypeRules`.
- The documentation does not say what `default` means. This package goes by its example.

## Official documentation

- [Broadcast Radio platform public API](https://broadcastradio.freshdesk.com/support/solutions/articles/101000535135-broadcast-radio-platform-public-api)

Checked on December 28, 2026, with three real stations.
