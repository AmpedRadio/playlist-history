# Rivendell

[Rivendell](https://github.com/ElvishArtisan/rivendell) is free radio automation software for Linux.

## How plays arrive

Rivendell sends them, with the script `pypad_urlwrite` that comes with it. Your address receives them as described in [web requests](web-request.md):

```php
use AmpedRadio\PlaylistHistory\Source\WebRequestReader;

if (! hash_equals($password, (string) ($_SERVER['PHP_AUTH_PW'] ?? ''))) {
    http_response_code(401);
    exit;
}

$reader = new WebRequestReader('rivendell', timeZone: new DateTimeZone('America/Chicago'));
$receiver->receive($reader->read('wxyz', (string) file_get_contents('php://input')));
```

The time zone is that of the Rivendell computer, because it sends its local time.

**Do not use `pypad_httpget`**, although it looks simpler. It breaks names with accents: "Beyoncé" is sent with a piece of the next song in it. That is a mistake in Rivendell, which cannot be repaired afterwards.

## Settings

In RDAdmin, choose Manage Hosts > your host > PyPAD Instances > Add, and pick `pypad_urlwrite.py`. Then edit its configuration:

```ini
[Url1]
Url=https://example.com/plays
Username=rivendell
Password=PASSWORD
FormatString={"title":"%t","artist":"%a","album":"%l","label":"%b","isrc":"%wi","duration":"%v","started_at":"%d(yyyy-MM-dd hh:mm:ss)","category":"%g","track_id":"%n"}
Encoding=3
ProcessNullUpdates=1
MasterLog=Onair
Aux1Log=No
Aux2Log=No
```

- `Encoding=3` is needed for names with quotes.
- `MasterLog=Onair` only sends what is on the air. Use `Yes` when you do not use the on-air flag.
- Rivendell sends with the method `PUT`. Your web server has to allow that.

## Message

```json
{"title":"Smooth","artist":"Santana","album":"Supernatural","label":"Arista","isrc":"USAR19900033","duration":"294","started_at":"2026-12-27 06:00:00","category":"MUSIC","track_id":"10477"}
```

## Fields

| Code | Field | Notes |
|---|---|---|
| `%t`, `%a`, `%l`, `%b`, `%wi` | `title`, `artist`, `album`, `label`, `isrc` | |
| `%v` | `duration` | Whole seconds |
| `%d(...)` | `started_at` | Local time |
| `%g` | `category` | The group of the cart, such as `MUSIC` |
| `%n` | `track_id` | The number of the cart |

## Good to know

- Tell your `TypeRules` what your groups are, such as `new TypeRules(categories: ['LEGAL' => ItemType::Jingle, 'TRAFFIC' => ItemType::Ad])`. By default `TRAFFIC` counts as talk, and in Rivendell it is often the group for ads.
- The same item is sent again when the next item changes. That does not add another play.
- When the log stops, nothing is sent. The last item ends by its length.

## Official documentation

- [How Rivendell sends what is playing](https://github.com/ElvishArtisan/rivendell/blob/master/docs/opsguide/pad.xml)
- [Codes](https://github.com/ElvishArtisan/rivendell/blob/master/docs/opsguide/metadata_wildcards.xml)
- [Settings of `pypad_urlwrite`](https://github.com/ElvishArtisan/rivendell/blob/master/apis/pypad/scripts/pypad_urlwrite.exemplar)

Checked on December 27, 2026, by running Rivendell's own code for the message. It has not been tried with a whole Rivendell system.
