# Triton

[Triton Digital](https://www.tritondigital.com/) streams many large commercial stations.

## How plays arrive

You ask. No key is needed:

```
GET https://np.tritondigital.com/public/nowplaying?mountName={mount}&numberToFetch=50
```

```php
use AmpedRadio\PlaylistHistory\Source\TritonSource;

$receiver->poll('wxyz', new TritonSource('WXYZFMAAC'));
```

`{mount}` is the stream's name at Triton, in capital letters. It is the last part of an address such as `https://playerservices.streamtheworld.com/api/livestream-redirect/WXYZFMAAC.aac`, without the ending `.aac` or `.mp3`.

Triton does not publish how often you may ask. Every 15 seconds is a good choice. The history is only asked for when a new item starts.

## Message

Shortened to what matters here. The newest item comes first:

```xml
<nowplaying-info-list>
  <nowplaying-info mountName="WXYZFMAAC" timestamp="1798372800" type="track">
    <property name="cue_time_duration"><![CDATA[294500]]></property>
    <property name="cue_time_start"><![CDATA[1798372800918]]></property>
    <property name="cue_title"><![CDATA[Smooth]]></property>
    <property name="track_album_name"><![CDATA[Supernatural]]></property>
    <property name="track_artist_name"><![CDATA[Santana]]></property>
    <property name="track_isrc"><![CDATA[USAR19900033]]></property>
  </nowplaying-info>
  <nowplaying-info mountName="WXYZFMAAC" timestamp="1798372770" type="ad">
    <property name="ad_type"><![CDATA[endbreak]]></property>
    <property name="cue_time_duration"><![CDATA[30000]]></property>
    <property name="cue_time_start"><![CDATA[1798372770000]]></property>
    <property name="cue_title"><![CDATA[Buy a car]]></property>
  </nowplaying-info>
</nowplaying-info-list>
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `type` | `type` | `ad` is an ad and `speech` is talk. `track` is not always a song, so that stays unknown |
| `cue_title` | `title` | Required |
| `cue_time_start` | `startedAt` | Milliseconds since 1970. Required |
| `cue_time_duration` | `duration` | Milliseconds. Some stations send `253.5` seconds, `4:13` or `00:04:13` |
| `track_artist_name` | `artist` | |
| `track_album_name` | `album` | |
| `track_album_publisher` | `label` | Can be a whole copyright line |
| `track_isrc` | `isrc` | |
| `track_id` | `sourceTrackId` | |

Not read: `program_id`, which can be anything from a cart number to the name of a show, and the year, genre and artwork. They are in the `payload` of the item that is playing.

## Good to know

- What is filled in depends on the station. In our sample most sent the length, about one song in ten had an album, and fewer had an ISRC.
- About half of the streams we tried gave an empty list. That looks the same as a name that does not exist, so check `nowPlaying()` after you set it up. The [stream itself](stream.md) can still have the names.
- Values such as `{isrc}` are fields that a station never filled in. They are left out.
- Stations also send jingles and slogans as `track`. They are shown until you add them to the `titles` of `TypeRules`.
- Triton shows the last item until there is another. The play still ends by its length, when the station sends that.
- An `endbreak` is the last ad before the music, and saved like any other.

## Official documentation

- [The 12-hour history service](https://help.tritondigital.com/docs/using-the-triton-digital-12-hour-history-service), which describes the request
- [Cue points](https://help.tritondigital.com/docs/cue-point-format), which describe most of the fields

Checked on December 27, 2026, with 120 streams.
