# Sources

Each page says how plays arrive, what the messages look like, which fields are read and where the service documents it.

| Source | Name | How plays arrive | Start time | Length | Kind of item | Missed plays |
|---|---|---|---|---|---|---|
| [Aiir](sources/aiir.md) | `aiir` | You ask | Yes | No | No | Last 100 items |
| [AzuraCast](sources/azuracast.md) | `azuracast` | Sent to you, or you ask | Yes | Yes | The playlist's name | Last few items, in the same message |
| [Broadcast Radio](sources/broadcast-radio.md), for Myriad | `broadcast-radio` | You ask | Yes | No | No | Last few items, in the same message |
| [CloudRadio](sources/cloudradio.md) | `cloudradio` | You ask | Yes | No | No | No |
| [HLS](sources/hls.md), for streams that end in `.m3u8` | `hls` | You look at the newest part | Sometimes | Sometimes | Ads, sometimes | No |
| [Icecast](sources/icecast.md) | `icecast` | You ask | When first seen | No | No | No |
| [Infomaniak](sources/infomaniak.md) | `infomaniak` | You ask | Yes | No | No | Last 100 items, in the same message |
| [laut.fm](sources/laut-fm.md) | `laut.fm` | You ask | Yes | Usually | Sometimes | Last 10 items, in the same message |
| [LibreTime and Airtime](sources/libretime.md) | `libretime` | You ask | Yes | Yes | The station's own track types | The last item |
| [Radio.co](sources/radio-co.md) | `radio.co` | You ask | Yes | No | No | Last 20 items |
| [Rivendell](sources/rivendell.md) | The one you choose | Sent to you | Yes | Yes | The cart's group | No |
| [SHOUTcast](sources/shoutcast.md) | `shoutcast` | You ask | Yes | No | No | Usually the last 10 or 20 items |
| [Stream](sources/stream.md), for almost any Icecast or SHOUTcast stream | `stream` | You listen for a moment | When first seen | Rarely | No | No |
| [Triton](sources/triton.md) | `triton` | You ask | Yes | Usually | Ads and talk | Last 50 items, from at most 12 hours |
| [Web requests](sources/web-request.md), for RadioBOSS, RadioDJ, mAirList, PlayIt Live and others | `web`, or the one you choose | Sent to you | If the program sends it | Usually | Usually | No |
| [Zetta](sources/zetta.md) | `zetta` | Sent to you | Yes | Yes | Yes | Items in the same message |

The name is what `$play->source` has, and what goes in `sourceRanking`. In the examples, `$receiver` is a [`PlayReceiver`](recording-plays.md#from-a-service).

## Adding a source

- For a service that sends messages to you, implement `MessageReaderInterface`. It turns one message into a `StationUpdate`.
- For a service that has to be asked, implement `SourceInterface`. When the history needs another request, implement `HistorySourceInterface`.

Treat everything in a message as untrusted, and leave a value out when it is not what you expect. `JsonData` from Track Metadata helps with that. Past items need a start time and `isPast: true`.

A new source in this package also needs a page here, with these parts: how plays arrive, an example message, the fields that are read, what to watch out for, and links to the official documentation with the date they were checked.
