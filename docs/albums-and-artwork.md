# Albums, artwork and links

[Song Library](https://github.com/AmpedRadio/song-library) looks every song up once, and remembers it for all of your stations. It is optional:

```bash
composer require ampedradio/song-library
```

```php
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\TrackMetadata\TrackProfiler;

$library = new SongLibrary(new SqlSongStorage($pdo), new TrackMetadataFinder(new TrackProfiler()));
$history = new PlaylistHistory($storage, songs: $library);

// In the background, such as every minute
$library->lookUpDue();

foreach ($history->details($history->recent('wxyz')) as $details) {
    $details->artist;
    $details->title;
    $details->album;
    $details->artwork;
    $details->links;
    $details->play->startedAt;
}
```

Recording never waits for a lookup. A new song is shown with the names from the source, and the rest appears once it is found. Songs that were played before are complete right away.

- To fix a song everywhere, use `$library->correct($play->songId, ...)`.
- To fix a single play, use `$history->correct($play->id, ...)`. Its own names are then always shown.
- To link plays from before you had a library, call `$history->linkSongs('wxyz')` once.

`search()` finds a play by its own names and by those in the library, so a song that you correct there is found under its new name right away. When more than 500 songs have the same words, the newest 500 are found that way.
