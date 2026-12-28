# Put it on your website

Three small classes for your own app: one saves what your station plays, one gives the current song, and one gives the songs of a day. Your framework does the rest, such as routes, scheduled tasks and templates.

## Set up

Create the [tables](storage.md#tables) in a migration, and build the history once, where your app sets up its services:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;

$history = new PlaylistHistory(
    new SqlPlayStorage($pdo),
    new HistoryConfig(timeZone: new DateTimeZone('America/Chicago')),
);
```

## 1. Collect the plays

```php
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;

final readonly class CollectPlays
{
    public function __construct(
        private PlayReceiver $receiver,
        private SourceInterface $source,
        private string $station,
    ) {}

    public function run(): void
    {
        $this->receiver->poll($this->station, $this->source);
    }
}
```

Give it the [source](README.md) that your station uses:

```php
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;

$collectPlays = new CollectPlays(new PlayReceiver($history), new RadioCoSource('s7ee52dd88'), 'wxyz');
$collectPlays->run();
```

Run it from a scheduled task, about every 15 seconds. Once a minute works too, but new songs then show up later. When the service cannot be reached, it throws a `SourceUnavailableException`, and the next run tries again.

Does your software send its songs to you, as Rivendell and RadioBOSS do? Then use [a page that receives them](sources/web-request.md) instead.

## 2. Show the current song

```php
use AmpedRadio\PlaylistHistory\PlaylistHistory;

final readonly class NowPlaying
{
    public function __construct(
        private PlaylistHistory $history,
        private string $station,
    ) {}

    /**
     * @return array{artist: string|null, title: string, artwork: string|null}|null Null when no song is playing.
     */
    public function song(): ?array
    {
        $play = $this->history->nowPlaying($this->station);

        if ($play === null) {
            return null;
        }

        [$details] = $this->history->details([$play]);

        return [
            'artist' => $details->artist,
            'title' => $details->title,
            'artwork' => array_first($details->artwork)?->url,
        ];
    }
}
```

Return this as JSON from a route, and let your page ask for it every 15 seconds.

## 3. Show the songs of a day

```php
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

final readonly class SongHistory
{
    public function __construct(
        private PlaylistHistory $history,
        private string $station,
    ) {}

    /**
     * @param string $date On the station's own clock, such as "2026-12-27".
     *
     * @return list<array{time: string, artist: string|null, title: string}> The newest first.
     */
    public function on(string $date): array
    {
        $local = $this->history->localTime($this->station);
        $day = $local->day($date);
        $page = $this->history->search(new PlayQuery($this->station, from: $day->from, until: $day->until, limit: 500));
        $songs = [];

        foreach ($this->history->details($page->plays) as $details) {
            $songs[] = [
                'time' => $local->of($details->play->startedAt)->format('g:i A'),
                'artist' => $details->artist,
                'title' => $details->title,
            ];
        }

        return $songs;
    }
}
```

Pass the list to your template. A date that does not exist throws an `InvalidArgumentException`, so answer that with a 404.

## Before you go live

- **Escape the names** in your templates and scripts, because they come from outside.
- **For artwork**, add [Song Library](albums-and-artwork.md). Until then, `artwork` is null. Read the [terms of each service](https://github.com/AmpedRadio/track-metadata/blob/master/docs/choosing-services.md#terms-to-know) before you show it.
- **To hide ads and slogans** that look like songs, add [rules for them](titles-and-types.md#songs-ads-jingles-and-talk).
