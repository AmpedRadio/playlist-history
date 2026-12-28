# Put it on your website

This guide puts what is playing now, and the songs of each day, on a station's website. It uses the working example in [examples/website](../examples/website), which needs no framework.

You need PHP 8.5+ on the web server, [Composer](https://getcomposer.org/), and a way to run a command every minute, such as cron.

## 1. Copy the example

```bash
mkdir my-station && cd my-station
composer require ampedradio/playlist-history ampedradio/song-library
cp -R vendor/ampedradio/playlist-history/examples/website/. .
```

| File | What it does |
|---|---|
| `Station.php` | The settings of your station |
| `install.php` | Creates the database, once |
| `collect.php` | Asks what is playing, and saves it |
| `look-up.php` | Finds albums, artwork and links |
| `public/now-playing.php` | Gives the current song to web pages, as JSON |
| `public/now-playing.js` | Shows the current song on a page, and keeps it up to date |
| `public/index.php` | A page with the current song, and the songs of each day |

## 2. Try it

It works right away, with a public station at laut.fm:

```bash
php install.php
php collect.php --once
php look-up.php
php -S localhost:8000 -t public
```

Open http://localhost:8000. You should see the current song and the last few before it. Finding the artwork can take a minute, and not every song has it.

## 3. Use your own station

Change these in `Station.php`:

- `ID`, `NAME` and `TIME_ZONE`.
- `USER_AGENT`, with the name of your website and a way to reach you.
- `source()`, with where your station's songs come from. [Sources](README.md) has a page for each one. When you only have a stream, use the [stream source](sources/stream.md), and ask less often.

Then delete the `data` folder and run `php install.php` again, so that you start with an empty history.

To use MySQL, MariaDB or PostgreSQL, change the `PDO` line too. `data` is then only used for lock files.

**When your software sends its songs to you**, as Rivendell, RadioBOSS and Zetta do, you do not need `source()` or `collect.php`. Add a page that receives them, as in [Web requests](sources/web-request.md) or [Zetta](sources/zetta.md), with `new PlayReceiver(new Station()->history)` as the `$receiver`.

## 4. Keep it running

Add two lines with `crontab -e`:

```
* * * * * php /path/to/my-station/collect.php >> /path/to/my-station/data/collect.log 2>&1
* * * * * php /path/to/my-station/look-up.php >> /path/to/my-station/data/look-up.log 2>&1
```

`collect.php` asks every 15 seconds until the minute is over. If one is still busy, the next one stops right away, so they never pile up.

Songs are only saved while this runs. Some sources can fill in what was missed, and [the table](README.md) says which.

## 5. Put it online

- **Only `public` may be reachable from the web.** Point your web server or hosting panel to that folder. The database and settings are next to it.
- With SQLite, the web server and cron both need to write to `data`. It is easiest when both run as the same user.

To show the current song on a page that you already have, add this to it, with the address of your own copy:

```html
<div data-now-playing aria-live="polite"></div>
<script src="/station/now-playing.js" defer></script>
```

The page has to be on the same domain. For another one, let it in at the top of `now-playing.php`:

```php
header('Access-Control-Allow-Origin: https://www.example.com');
```

## Before you go live

- **Artwork and song details have terms.** Apple only allows its artwork near a badge that links to its store, and MusicBrainz asks commercial stations for a paid plan. [Choosing services](https://github.com/AmpedRadio/track-metadata/blob/master/docs/choosing-services.md) explains them, and how to leave a service out. The example shows plain links, not badges.
- **Names come from outside.** The example escapes all of them. Do the same when you change the pages.
- **Ads and slogans may show up as songs** when the source does not tell them apart. [Songs, ads, jingles and talk](../README.md#songs-ads-jingles-and-talk) shows how to hide them.

## When something is wrong

| What you see | What to do |
|---|---|
| "no such table" or "unable to open database file" | Run `php install.php` |
| "table playlist_plays already exists" | It is already installed, so there is nothing to do |
| No songs | Run `php collect.php --once`, and read `data/collect.log` |
| The songs are right, but the times are not | Check `TIME_ZONE` |
| Songs have no artwork | Run `php look-up.php`. Songs that were not found are tried again after a day |
