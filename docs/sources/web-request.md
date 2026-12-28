# Web requests

Most playout software can call a web address when an item starts, and lets you choose what it sends. This page has the text to use for each one.

## How plays arrive

You make a web address, and the software calls it. This example works without a framework:

```php
use AmpedRadio\PlaylistHistory\Source\WebRequestReader;

if (! hash_equals($secretKey, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit;
}

$message = $_SERVER['REQUEST_METHOD'] === 'GET' ? $_SERVER['QUERY_STRING'] : (string) file_get_contents('php://input');
$receiver->receive(new WebRequestReader('radioboss')->read('wxyz', $message));
```

- **Check a key.** Anyone who knows the address can add plays. Most software can only set an address, so the key goes in there. Use a long random one, another one for each station, and an `https` address when the software can.
- The key can end up in the logs of your web server. Prefer a user name and password when the software has them.
- Pass the address or form as it was sent, not `$_GET`. Some software does not write "&" correctly, and the reader repairs that.
- The name you give, such as "radioboss", is saved as the play's `source`.

## Messages

The end of the address, or the same as a form:

```
artist=Santana&title=Smooth&album=Supernatural&duration=294&started_at=2026-12-27T12:00:00Z
```

Or JSON:

```json
{"artist": "Santana", "title": "Smooth", "album": "Supernatural", "duration": 294}
```

## Fields

| Field | Used as | Notes |
|---|---|---|
| `title` | `title` | Required. "Artist - Title" is split when there is no `artist`. When it is empty, the message is ignored |
| `artist` | `artist` | |
| `album`, `label`, `isrc` | The same | |
| `duration` | `duration` | Seconds, or a length such as `4:54` or `01:04:54` |
| `duration_ms` | `duration` | Milliseconds, for software that has nothing else |
| `started_at`, `ended_at` | `startedAt`, `endedAt` | `2026-12-27T12:00:00Z`, or seconds or milliseconds since 1970 |
| `type` | `type` | `song`, `ad`, `promo`, `jingle`, `talk` or `other`. Anything else is used as the category |
| `category` | `category` | Your `TypeRules` say what each one is |
| `play_id` | `sourcePlayId` | Only when it is new for every play |
| `track_id` | `sourceTrackId` | |

Other fields are not read or saved, and that includes your key.

A time without a time zone is only used when you say which one it is:

```php
new WebRequestReader('playoutone', timeZone: new DateTimeZone('America/Chicago'));
```

For software that has its own names for the fields:

```php
new WebRequestReader('other', fields: ['title' => 'song', 'duration' => 'length']);
```

## Settings for each program

Put your own address and key in place of `https://example.com/plays?key=KEY`.

### RadioBOSS

Settings > Reports > Nowplaying notifications. Turn on notifications, and add this address with the encoding UTF8:

```
https://example.com/plays?key=KEY&artist=%artist&title=%title&album=%album&label=%publisher&duration=%seconds
```

### RadioDJ

The "Now Playing Info" plugin > Web Export. Use the method GET (CUSTOM), the address `https://example.com/plays?key=KEY&`, and this as Custom Data:

```
artist=$artist_enc$&title=$title_enc$&album=$album_enc$&label=$label_enc$&isrc=$isrc$&duration=$durationinSeconds$&category=$track-type$&track_id=$track_id$
```

RadioDJ sends the type as a number, so tell your rules what they mean:

```php
use AmpedRadio\PlaylistHistory\Config\TypeRules;
use AmpedRadio\PlaylistHistory\Play\ItemType;

new TypeRules(categories: [
    '0' => ItemType::Song, '1' => ItemType::Jingle, '2' => ItemType::Jingle, '3' => ItemType::Talk, '4' => ItemType::Ad,
    '5' => ItemType::Other, '8' => ItemType::Talk, '9' => ItemType::Song, '10' => ItemType::Talk, '14' => ItemType::Promo,
]);
```

### mAirList

Configuration > Logging > Add > HTTP GET. The Base URL is `https://example.com/plays`. Add these parameters:

| Name | Value |
|---|---|
| `key` | Your key |
| `artist` | `%a` |
| `title` | `%b` |
| `duration` | `%l` |
| `category` | `%J` |
| `play_id` | `%g` |
| `track_id` | `%U` |

Only log when an item starts, not when it stops. HTTP POST is sent in another form (multipart), which this reader does not read.

### PlayIt Live

Tools > Now Playing > Targets > Add New, of the type HTTP Web Request. Use the method POST, the address `https://example.com/plays?key=KEY`, and this body:

```
{"artist":"{{json-artist}}","title":"{{json-title}}","isrc":"{{json-isrc}}","duration":"{{duration}}","started_at":"{{startedUtc}}","type":"{{json-type}}","track_id":"{{trackid}}"}
```

Set the Fallback Template to `^IGNORE^`, or other text can be saved as a song.

### PlayoutONE

Monitor > Station Settings > Metadata outputs, with an HTTP output:

```
https://example.com/plays?key=KEY&artist=%%Artist%%&title=%%Title%%&album=%%Album%%&label=%%Label%%&isrc=%%ISRC%%&duration=%%DurationSE%%&started_at=%%AirtimeUNIX%%&category=%%Type%%
```

The Standard edition does not have all of these.

### MegaSeg

Preferences > Logs > Send To Server:

```
https://example.com/plays?key=KEY&artist=%Artist%&title=%Title%&album=%Album%
```

### Radiologik DJ

Settings > Publishing, in one of the two GET URLs:

```
https://example.com/plays?key=KEY&artist=<a>&title=<t>&album=<l>&label=<p>&isrc=<i>&duration=<s>
```

### Rivendell

See [its own page](rivendell.md), because the simplest way breaks names with accents.

### ProppFrexx ONAIR

Run this command on the event `Streaming.OnSongTitleChanged`:

```
EXEC_SEND_HTTP_GET https://example.com/plays?key=KEY&artist=${artist}&title=${title}&album=${album}
```

## Good to know

- Most programs only say when an item starts, so the end is estimated.
- Leave out jingles and ads in the program itself when you do not want them in the history at all.
- Text for when nothing is playing, such as the name of the station, looks like a song. Turn it off, or add it to the `titles` of your `TypeRules`.
- Some programs can wait before they send, to match the delay of the stream. Without `started_at`, the play then starts that much later.

## Official documentation

- RadioBOSS: [notifications](https://manual.djsoft.net/radioboss/en/http_request.htm) and [codes](https://manual.djsoft.net/radioboss/en/title-format-variables.htm)
- RadioDJ: [plugin](https://www.radiodj.ro/tutorials/now-playing-info-plugin.html) (2014) and [codes](https://docs.radionemiers.com/docs/RadioDJ_Stream_Variables.pdf) (2017)
- mAirList: [example](https://wiki.mairlist.com/tutorials:other:online_playlist_on_your_website_with_php_mysql) and [codes](https://wiki.mairlist.com/reference:logging_variables)
- PlayIt Live: [targets](https://docs.playitsoftware.com/PlayItLive/218/tools/edit-now-playing-target/) and [codes](https://docs.playitsoftware.com/PlayItLive/218/tools/now-playing-placeholders/)
- PlayoutONE: [outputs](https://support.aiir.com/article/1101-metadata-outputs-in-monitor) and [codes](https://support.aiir.com/article/424-metadata-options)
- MegaSeg: [questions and answers](https://www.megaseg.com/faq/)
- Radiologik DJ: [help](https://macinmind.com/Help/Radiologik/DJ/index.htm)
- ProppFrexx ONAIR: [answer by the developer](https://radio42.com/proppfrexx/forum/viewtopic.php?p=3997) (2014)

Checked on December 27, 2026. The settings come from these pages, and have not been tried in the programs themselves.
