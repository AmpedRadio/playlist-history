# SHOUTcast

[SHOUTcast](https://www.shoutcast.com/) is server software that sends a stream to its listeners. This is for version 2 (DNAS 2).

## How plays arrive

You ask. No key is needed, but the server's owner can hide these pages:

```
GET https://stream.example.com:8000/stats?sid=1&json=1
GET https://stream.example.com:8000/played?sid=1&type=json
```

```php
use AmpedRadio\PlaylistHistory\Source\ShoutcastSource;

$receiver->poll('wxyz', new ShoutcastSource('https://stream.example.com:8000', streamId: 1));
```

`sid` is the stream's number on the server, and is 1 for most. Ask about every 15 seconds. The history (`/played`) is only asked for when a new item starts. If it is hidden, pass `hasHistory: false`.

Many streams come from automation software that can report plays itself, with more details. Use that instead when you can.

## Messages

`/stats`, shortened to what matters here:

```json
{
  "servertitle": "WXYZ",
  "songtitle": "Santana - Smooth",
  "streamstatus": 1,
  "streampath": "/live.mp3",
  "version": "2.6.1.777 (posix(linux x64))"
}
```

`/played`, with usually 10 or 20 items. The first is the current one:

```json
[
  {"playedat": 1798372800, "title": "Santana - Smooth", "metadata": {"tit2": "Santana - Smooth"}},
  {"playedat": 1798372545, "title": "Dido - Thank You", "metadata": {"tit2": "Dido - Thank You"}}
]
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `streamstatus` | Off air when it is not 1 | Required |
| `songtitle` | `artist` and `title` | One text, split at " - " or by your [title format](../titles-and-types.md#titles-with-something-extra). Can be empty |
| `[].title` | `artist` and `title` | From `/played` |
| `[].playedat` | `startedAt` | Unix time, in seconds. Also gives the current item its start time |

Not read: `metadata`, which only repeated the title on the servers that were checked. The `/stats` message is kept as the play's `payload`.

## Good to know

- There is no length, album, ISRC or kind of item.
- Without the history, the start time is when a new text was first seen.
- Everything the stream shows is saved, such as slogans and jingles, and shown until you add it to the `titles` of `TypeRules`.
- A stream number that does not exist looks the same as a station that is off air.
- SHOUTcast 1 does not have these pages, and is not supported.

## Official documentation

The original pages are gone. This is a copy from 2015:

- [JSON responses](https://sc-mirror.shoutca.st/docs/DNAS_Server_JSON_Responses.html), which does not mention `/played`

Checked on December 27, 2026, with public servers that run 2.6.1.
