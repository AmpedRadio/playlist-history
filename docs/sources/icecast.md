# Icecast

[Icecast](https://icecast.org/) is free software that sends a stream to its listeners.

## How plays arrive

You ask. No key is needed, but the server's owner can turn this page off:

```
GET https://stream.example.com:8443/status-json.xsl
```

```php
use AmpedRadio\PlaylistHistory\Source\IcecastSource;

$receiver->poll('wxyz', new IcecastSource('https://stream.example.com:8443', '/live.mp3'));
```

The second value is the stream's mount point, which is the end of its address. Ask every 10 to 15 seconds, because the start time is when a new text was first seen.

Many streams come from automation software that can report plays itself, with more details. Use that instead when you can.

## Message

Shortened to what matters here. `source` is a list, or a single object when there is only one stream:

```json
{
  "icestats": {
    "server_id": "Icecast 2.4.4",
    "source": [
      {
        "listenurl": "http://stream.example.com:8000/live.mp3",
        "server_name": "WXYZ",
        "server_type": "audio/mpeg",
        "title": "Santana - Smooth"
      }
    ]
  }
}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `listenurl`, or `mount` | To find the stream | Only the mount point is compared |
| `title` | `artist` and `title` | Usually one text, split at " - " or by your [title format](../titles-and-types.md#titles-with-something-extra). `display-title` is used when it is missing |
| `artist` | `artist` | Mostly for Ogg streams |

Not read: `metadata_updated`, which only some versions have, and `playlist`, which has no times.

The `payload` only has the fields about the stream itself. The full message can have the server owner's address, and some versions list the addresses of listeners.

## Good to know

- The station is off air when the server does not have the stream. A wrong mount point looks the same, so check `nowPlaying()` after you set it up.
- There is no start time, length, album, ISRC, kind of item or history. Items played while you were not asking are missed.
- Everything the stream shows is saved, such as slogans and web addresses, and shown until you add it to the `titles` of `TypeRules`.
- Version 2.5 calls this page deprecated, but still has it.

## Official documentation

- [Server statistics](https://icecast.org/docs/icecast-trunk/server_stats/)
- [What changed in 2.5](https://icecast.org/news/icecast-release-2_5-beta3/)

Checked on December 27, 2026, with public servers that run 2.4.4, 2.5.0 and the "kh" version of 2.4.0.
