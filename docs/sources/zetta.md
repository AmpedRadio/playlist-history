# RCS Zetta

[Zetta](https://www.rcsworks.com/zetta/) is automation software for radio stations, in the studio or as ZettaCloud.

## How plays arrive

Zetta sends a message when an item starts. Version 4.2 and later can send it as an HTTP `POST` request:

```php
use AmpedRadio\PlaylistHistory\Source\ZettaReader;

$receiver->receive(new ZettaReader()->read('wxyz', $requestBody));
```

In Zetta, open Configuration > System, and the tab "Now Playing Export", or "Live Metadata" in newer versions. Then set:

| Setting | Value |
|---|---|
| Format | Zetta Full (best) or Zetta Lite |
| Output | Empty, so that the whole message is sent |
| Number of items | 3, so that no item is missed when several start close together |
| Data encoding | UTF8 |
| Device | HTTP |
| Method | POST |
| URL, user and password | Yours. Use an `https` address |

Also start the service of the same name in the Startup Manager. Names differ a little between versions.

The message is not signed. Check the user name and password (HTTP Basic) before you read it. Use a separate address for each station, because the station in the message is not read.

Zetta can also send over TCP, UDP or a serial port. This package does not listen for those. If your own program does, pass one whole message at a time to `ZettaReader`, from `<ZettaClipboard` to `</ZettaClipboard>`, or the same for `ZettaLite`.

If you use your own template in "Output", make a `PlayReport` from what you receive instead.

## Messages

Zetta Full, shortened to what matters here:

```xml
<ZettaClipboard Version="0.0.0" MessageType="0">
  <Station StationID="3" Name="WXYZ" CallLetters="WXYZ"/>
  <LogEvents>
    <LogEvent LogEventID="5003" AirStarttime="2026-12-27T12:00:00Z" AirStoptime="2026-12-27T12:04:54Z" StatusCode="2" LastStarted="true">
      <AssetEvent>
        <Asset AssetID="812" AssetTypeID="1" AssetTypeName="Song" Title="Smooth" Label="Arista" ISRC="USAR19900033">
          <Resource Length="294.5"/>
          <Artist Name="Santana"/>
          <Album Name="Supernatural"/>
          <StationSpecific><Category Name="G1" LongName="Gold 1"/></StationSpecific>
        </Asset>
      </AssetEvent>
    </LogEvent>
  </LogEvents>
</ZettaClipboard>
```

Zetta Lite:

```xml
<ZettaLite Version="0.0.0">
  <LogEventCollection>
    <LogEvent Type="SONG" StartTime="2026-12-27T12:00:00.0000651Z" Status="CURRENT" Duration="04:54" ZettaId="5003">
      <Asset Type="SONG" AssetTypeName="Song" Title="Smooth" ZettaId="812" TotalLength="294.5" Artist1="Santana" Album1="Supernatural"/>
    </LogEvent>
    <LogEvent Type="SPOT" StartTime="2026-12-27T12:04:54.0000651Z" Status="READY" Duration="01:00" ZettaId="5005">
      <Asset Type="SPOT" AssetTypeName="Spot" Title="Buy a car" ZettaId="901" TotalLength="60" Sponsor1="Example Cars"/>
    </LogEvent>
  </LogEventCollection>
</ZettaLite>
```

## Fields

| Zetta Full | Zetta Lite | Used as | Notes |
|---|---|---|---|
| `LogEvent@LogEventID` | `LogEvent@ZettaId` | `sourcePlayId` | 0 is ignored. Items played from outside the log have it |
| `LogEvent@AirStarttime` | `LogEvent@StartTime` | `startedAt` | In UTC. The local times are not read |
| `Asset@Title` | `Asset@Title` | `title` | Without one, the item is left out |
| `Artist@Name` | `Asset@Artist1`, `Artist2`... | `artist` | Several are joined with " & " |
| `Album@Name` | `Asset@Album1` | `album` | Only the first |
| `Asset@AssetTypeName` | `Asset@AssetTypeName` or `Type` | `type` | See below |
| `Category@Name` | `Asset@Category` | `category` | The type's name is used when there is none |
| `Resource@Length` | `Asset@TotalLength` | `duration` | In seconds. `LogEvent@Duration` is used when there is none |
| `Asset@ISRC`, `Asset@Label` | Not in the examples | `isrc`, `label` | Often empty |
| `Asset@AssetID` | `Asset@ZettaId` | `sourceTrackId` | |

A Song is saved as a song, a Spot as an ad, and a Link as "other". Any other type is unknown until you add it, or the category, to the `categories` of `TypeRules`.

The whole message is kept as the play's `payload`. It can hold sponsors and the paths of files in the studio, so do not show it to visitors.

## Which item is playing

A message can hold items that have finished, and items that come next:

1. The item with `LastStarted="true"` is playing.
2. Otherwise it is the last one with `Status="CURRENT"` or `StatusCode="2"`.
3. Otherwise, when there is no `Status`, it is the first one.

Items before it that had started too are added to the history. Items that come next are ignored.

RCS does not publish what the values of `StatusCode` mean. That 2 means "started" comes from a conversion script by RCS. A public example has 1 for all of its items, which is why the third rule exists.

## Good to know

- A message about a task, such as a change to live assist, has no title and is ignored.
- The first line can name the wrong encoding. The reader looks at the text itself instead.

## Official documentation

RCS only gives its documentation to customers. These pages are public:

- [RCS on sending over HTTP](https://www.rcsworks.com/blog/playback-while-recording/)
- [Setup by iono.fm](https://support.iono.fm/docs/stream-now-playing-zetta), for Zetta Lite over HTTP
- [Setup by Radioplayer](https://support.radioplayer.co.uk/support/solutions/articles/48001242001-integration-with-rcs-zetta), for Zetta Full
- [Example of Zetta Full](https://downloads.ccsystems.io/cleanstream/Lua%20Engine%20Functions.pdf), at the end of the document
- [Example of Zetta Lite](https://pira.cz/forum/index.php?topic=935.0)
- [Conversion script by RCS](https://userguides.tritondigital.com/pdfs-int/Triton-ZettaFull.xml)

Checked on December 27, 2026, against these examples. It has not been tried with a real Zetta system.
