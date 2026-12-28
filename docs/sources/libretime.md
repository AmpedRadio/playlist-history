# LibreTime and Airtime

[LibreTime](https://libretime.org/) is free software to run a radio station. It started as a copy of Airtime, and [Airtime Pro](https://www.airtime.pro/) is a hosted service. Both give the same message.

## How plays arrive

You ask. No key is needed when the station allows others to read its schedule, which is a setting in its preferences:

```
GET https://wxyz.airtime.pro/api/live-info-v2?timezone=UTC&days=1&shows=1
```

```php
use AmpedRadio\PlaylistHistory\Source\LibreTimeSource;

$receiver->poll('wxyz', new LibreTimeSource('https://wxyz.airtime.pro'));
```

Every 15 to 30 seconds is a good choice. Airtime Pro answers with status 429 when it gets too many requests, and seems to count all of its stations together. Spread them out when you follow several.

## Message

Shortened to what matters here:

```json
{
  "station": {"timezone": "UTC"},
  "tracks": {
    "previous": {
      "starts": "2026-12-27 11:55:00",
      "ends": "2026-12-27 11:59:58",
      "type": "track",
      "name": "Simon &amp; Garfunkel - The Boxer",
      "metadata": {"id": 811, "track_title": "The Boxer", "artist_name": "Simon &amp; Garfunkel"}
    },
    "current": {
      "starts": "2026-12-27 12:00:00",
      "ends": "2026-12-27 12:04:54",
      "type": "track",
      "name": "Santana - Smooth",
      "metadata": {
        "id": 812,
        "track_title": "Smooth",
        "artist_name": "Santana",
        "album_title": "Supernatural",
        "label": "Arista",
        "isrc_number": "USAR19900033",
        "track_type_id": 3
      }
    }
  }
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `metadata.track_title`, `metadata.artist_name` | `title`, `artist` | |
| `name` | `artist` and `title` | When there is no `track_title`, such as for live shows and other streams |
| `starts`, `ends` | `startedAt`, `duration` | Only when `station.timezone` is UTC, which the source asks for |
| `ends` of `previous` | `endedAt` | Unless the next item started before it |
| `metadata.album_title`, `metadata.label`, `metadata.isrc_number` | `album`, `label`, `isrc` | |
| `metadata.track_type_id`, or `type` | `category` | |
| `metadata.id` | `sourceTrackId` | |

Texts are sent as HTML, such as `&amp;`, and are turned back into normal text.

Not read: `next`, `shows` and `sources`. The `payload` leaves out the names of files and who added them.

## Good to know

- Give the station's track types a meaning with your `TypeRules`. They are numbers here, and `https://wxyz.example.com/api/track-types` lists them. For example `new TypeRules(categories: ['3' => ItemType::Jingle])`.
- During a live show there is usually only the name of the show, with the category `livestream`. The songs in it are not reported.
- Many stations play whole shows as one file, so a play can take hours.
- Only the last item before the current one is given. Short items can be missed when you ask less often.
- When nothing is planned, there is no current item. The station is not marked as off air, because this also happens for a moment between items.

## Official documentation

- [LibreTime API](https://libretime.org/docs/developer-manual/legacy-api/)
- [The code that makes the message](https://github.com/libretime/libretime/blob/main/legacy/application/models/Schedule.php)

Checked on December 27, 2026, with the code of LibreTime 4.5.0, one public LibreTime station and about 30 Airtime Pro stations.
