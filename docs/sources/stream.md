# Stream

Most Icecast and SHOUTcast streams have the name of the song inside them, for players to show. This source reads it from there. It needs nothing but the address that listeners use.

Use another source when you can. This one has the fewest details, and works when a server hides its [Icecast](icecast.md) or [SHOUTcast](shoutcast.md) status page.

## How plays arrive

You listen for a moment. The source opens the stream, waits for the first text, and hangs up. That mostly takes about a second, and stops after about 15.

```php
use AmpedRadio\PlaylistHistory\Source\StreamSource;

$receiver->poll('wxyz', new StreamSource('https://stream.example.com/live.mp3'));
```

- **Every check counts as a listener** in the station's own numbers, for a moment. Ask every 30 seconds or so, and only for stations that agree to it. Give your app a name they can recognize:

  ```php
  use AmpedRadio\PlaylistHistory\Http\StreamInfoFetcher;

  new StreamSource($url, fetcher: new StreamInfoFetcher(userAgent: 'my-app/1.0'));
  ```

- **Many streams send you on to another server.** That is refused unless you list the host, so that a stream cannot make your server open private addresses. The error names the host that is missing.

  ```php
  new StreamSource('https://stream.example.com/live', otherHosts: ['*.example.net']);
  ```

- An `https` address may not send you on to an `http` one. Use the `http` address from the start when a station has nothing else.
- Never let visitors choose the address.

## Message

The request has the header `Icy-MetaData: 1`. The answer has a header such as `icy-metaint: 16000`, which means that a text follows after every 16,000 bytes of sound:

```
StreamTitle='Santana - Smooth';StreamUrl='&artist=Santana&title=Smooth&album=Supernatural&duration=294000';
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `StreamTitle` | `artist` and `title` | Split at " - " or by your [title format](../titles-and-types.md#titles-with-something-extra). Ignored when it has no letters or numbers |
| `StreamUrl` | `artist`, `title`, `album`, `duration` | Only when it has these inside. Mostly it is empty or a web address |
| `adw_ad` | `type` | An ad when it is `true` |

A `duration` of 10,000 or more is in milliseconds, and a smaller one in seconds.

The `payload` only has these fields. Others can hold codes for a single listener.

## Good to know

- There is no start time, ISRC or history. Items played while you were not asking are missed.
- Some services play an ad first to everyone who starts to listen. You then get the ad, or nothing, instead of the song that others hear.
- Everything the stream shows is saved, such as slogans and the name of the station, and shown until you add it to the `titles` of `TypeRules`.
- Some streams have their own order, such as `Smooth~Santana~~1999`. Use a title format such as `{title}~{artist}~{anything}`.
- For HLS (`.m3u8`), use the [HLS source](hls.md).
- This does not work with playlists (`.m3u`, `.pls`), most Ogg streams, or SHOUTcast 1 servers that answer with `ICY 200 OK`. Use the address inside the playlist.

## Official documentation

There is no official standard. These describe it best:

- [Triton: metadata in Icecast streams](https://help.tritondigital.com/docs/icecast-metadata)
- [NRSC-G304: metadata for streaming audio](https://www.nrscstandards.org/standards-and-guidelines/documents/guidelines/nrsc-g304.pdf) (PDF)

Checked on December 27, 2026, with about 100 public streams.
