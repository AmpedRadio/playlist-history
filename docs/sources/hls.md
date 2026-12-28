# HLS

HLS cuts a stream into pieces of a few seconds, and lists the newest ones in a playlist whose address mostly ends in `.m3u8`. Some stations put the name of the song in there. This source reads it. It needs nothing but the address that listeners use.

**Most HLS streams do not name the song.** Of 250 public ones we tried, about 1 in 10 did. Try yours first, and use another source when you can.

## How plays arrive

You look at the newest part. The source reads the playlist, and takes the one with the lowest quality when there are several. It downloads the newest pieces of sound only when the playlist has no names.

```php
use AmpedRadio\PlaylistHistory\Source\HlsSource;

$receiver->poll('wxyz', new HlsSource('https://stream.example.com/live.m3u8'));
```

- **Many streams use more than one host.** The others are refused unless you list them, so that a stream cannot make your server open private addresses. The error names the host that is missing.

  ```php
  new HlsSource('https://stream.example.com/live.m3u8', otherHosts: ['*.example.net']);
  ```

- **Some stations only name a song when it starts.** Look through more pieces, so that they cover the time between two checks. With pieces of 5 seconds and a check every 30 seconds, take 8:

  ```php
  new HlsSource($url, pieces: 8);
  ```

- Ask every 30 seconds or so, and only for stations that agree to it. Give your app a name they can recognize:

  ```php
  use AmpedRadio\PlaylistHistory\Http\HlsFetcher;

  new HlsSource($url, fetcher: new HlsFetcher(userAgent: 'my-app/1.0'));
  ```

- One look takes 15 seconds at most, with all of its files. `maxTime` changes that.
- Never let visitors choose the address.

## Message

There are three places for the names. The first one that has them is used.

**1. In the playlist, next to the newest piece.** Stations on Revma do this, such as those of iHeart:

```
#EXTINF:10,title="Smooth",artist="Santana",url="song_spot=\"M\" length=\"00:04:54\""
```

**2. In a date range in the playlist.** This is the only one that says when the song started:

```
#EXT-X-DATERANGE:ID="1",START-DATE="2026-12-27T12:00:00Z",X-ARTIST="Santana",X-TITLE="Smooth"
```

**3. In ID3 tags inside the sound,** the same as in an MP3 file.

When none of them has a name, the text next to the newest piece is used, such as `#EXTINF:10,Santana - Smooth`.

## Fields

| Playlist | Date range | ID3 | Used as | Notes |
|---|---|---|---|---|
| `title` | `X-TITLE` | `TIT2`, or `TIT1` without it | `title` | Split at " - " or by your [title format](../titles-and-types.md#titles-with-something-extra) when there is no artist |
| `artist` | `X-ARTIST` | `TPE1` | `artist` | |
| | | `TALB` | `album` | |
| | | `TPUB` | `label` | |
| | | `TSRC` | `isrc` | |
| `length` inside `url` | `DURATION` or `PLANNED-DURATION` | `TLEN` | `duration` | Less than a second in `TLEN` is ignored |
| | `START-DATE` | `cue_time_start` from Triton | `startedAt` | |
| `song_spot` inside `url` | | | `category` | `M` for music |
| | | `cue_type` from Triton | `type` | An ad when it is `ad` |

The `payload` only has these fields. Others can hold codes for a single listener.

## Good to know

- There is no history. Items played while you were not asking are missed.
- The playlist is a little ahead of what listeners hear, mostly by 10 to 30 seconds.
- Without a start time, a play starts when it is first seen.
- Some stations send their own name or slogan, or a code such as `ADWTAG_220000_0`. Those are saved and shown until you add them to the `titles` of `TypeRules`.
- Some stations have their own order, such as `Smooth * Santana * 4614`. Use a title format such as `{title} * {artist} * {anything}`.
- A few servers compress their playlist even when we ask them not to. Those are refused.
- Tags in encrypted streams cannot be read. Names in their playlist can.

## Official documentation

- [RFC 8216: HTTP Live Streaming](https://www.rfc-editor.org/rfc/rfc8216)
- [Apple: timed metadata for HLS](https://developer.apple.com/library/archive/documentation/AudioVideo/Conceptual/HTTP_Live_Streaming_Metadata_Spec/Introduction/Introduction.html)
- [ID3 version 2.4, a copy of the standard](https://mutagen-specs.readthedocs.io/en/latest/id3/id3v2.4.0-frames.html)

They describe where the names go, but not `title=""` in the playlist or `X-TITLE`. Those are what stations really send.

Checked on December 28, 2026, with 250 public streams.
