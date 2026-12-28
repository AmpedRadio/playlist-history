# AzuraCast

[AzuraCast](https://www.azuracast.com/) is free software to run web radio stations on your own server.

## How plays arrive

**AzuraCast sends them (best).** Add a web hook of the type "Generic Web Hook" to the station, with your address and the trigger for when the song changes. AzuraCast sends a `POST` request with the message as JSON.

```php
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;

$update = new AzuraCastReader()->read('wxyz', $requestBody);
$receiver->receive($update);
```

The request is not signed. Set a user name and password on the web hook, and check them (HTTP Basic) before you read the message. Use an `https` address.

**You ask.** Without a key, for stations with a public page:

```
GET https://radio.example.com/api/nowplaying/{station}
```

```php
use AmpedRadio\PlaylistHistory\Source\AzuraCastSource;

$receiver->poll('wxyz', new AzuraCastSource('https://radio.example.com', 'my_station'));
```

`{station}` is the station's short name or number. AzuraCast's own example asks every 15 seconds, and waits 30 seconds after a failure.

Both give the same message.

## Message

Shortened to what matters here:

```json
{
  "station": {"id": 1, "name": "WXYZ", "shortcode": "wxyz"},
  "live": {"is_live": false, "streamer_name": ""},
  "now_playing": {
    "sh_id": 513666,
    "played_at": 1798372800,
    "duration": 287,
    "playlist": "Gold",
    "song": {
      "id": "bd9c4e8555b46915f48160323702d0af",
      "text": "Santana - Smooth",
      "artist": "Santana",
      "title": "Smooth",
      "album": "Supernatural",
      "isrc": "USAR19900033"
    },
    "elapsed": 132,
    "remaining": 155
  },
  "song_history": [
    {"sh_id": 513664, "played_at": 1798372545, "duration": 247, "playlist": "Gold", "song": {"artist": "Dido", "title": "Thank You"}}
  ],
  "is_online": true
}
```

## Fields

The items in `song_history` have the same fields as `now_playing`, without `elapsed` and `remaining`.

| Field | Used as | Notes |
|---|---|---|
| `is_online` | Off air when it is not true | Required |
| `now_playing.sh_id` | `sourcePlayId` | Different for every play |
| `now_playing.played_at` | `startedAt` | Unix time, in seconds |
| `now_playing.duration` | `duration` | In seconds |
| `now_playing.playlist` | `category` | See below |
| `now_playing.song.artist` | `artist` | Can be empty |
| `now_playing.song.title` | `title` | `song.text`, usually "Artist - Title", is used when this is empty |
| `now_playing.song.album` | `album` | Often empty |
| `now_playing.song.isrc` | `isrc` | Often empty |
| `now_playing.song.id` | `sourceTrackId` | The same for every play of the song |
| `song_history` | Plays that were missed | Only the last few |

Not read: `listeners`, `playing_next`, `live`, `streamer`, `is_request`, `genre`, `lyrics`, `art` and `custom_fields`. The whole message is kept as the play's `payload`, so they can still be read later.

## Good to know

- AzuraCast does not say what kind of item is playing, so the name of the playlist is used. A playlist named "Jingles" or "Promos" is recognized. Add others to the `categories` of `TypeRules`.
- Add your music playlists there too, such as `'Gold' => ItemType::Song`. Without that, a real song shorter than 30 seconds is taken for something else.
- A station can say for hours that the same item is playing, such as a pause. It stops being "now playing" 15 minutes after its length has passed. `quietAfter` changes that.

## Official documentation

- [Now playing data](https://docs.azuracast.com/en/developers/now-playing-data)
- [API](https://docs.azuracast.com/en/developers/apis), and its [OpenAPI file](https://raw.githubusercontent.com/AzuraCast/AzuraCast/main/web/static/openapi.yml) (see `Api_NowPlaying`)
- Web hook, only documented by its source code: [what is sent](https://github.com/AzuraCast/AzuraCast/blob/main/backend/src/Webhook/Connector/Generic.php) and [when](https://github.com/AzuraCast/AzuraCast/blob/main/backend/src/Webhook/Enums/WebhookTriggers.php)

Checked on December 27, 2026, with the API of a public station. The web hook has not been tried with a real server.
