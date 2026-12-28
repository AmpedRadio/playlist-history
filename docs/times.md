# Times

All times are saved and returned in UTC. `startIsEstimated` is true when the source did not say when an item started. `endIsEstimated` is true when the end was worked out from the next item or the length. Two plays never overlap: when an item starts before the reported end of the last one, that end is moved and marked as estimated. A silence is not counted as playing when the length is known, or when the item was named for a while. An item that was named only once, without a length, ends after `quietAfter` at the latest. Call `$history->stop('wxyz')` when a source says that it stopped. An item that a source keeps naming for `quietAfter` past its length, or for more than a day, is no longer playing.

To show and search by the station's own clock, set its time zone:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

$history = new PlaylistHistory($storage, new HistoryConfig(
    timeZone: new DateTimeZone('America/New_York'),
    stationTimeZones: ['wxyz' => new DateTimeZone('America/Chicago')],
));

$local = $history->localTime('wxyz');
$local->of($play->startedAt)->format('g:i A');

$day = $local->day('2026-12-27'); // Or days('2026-12-01', '2026-12-31')
$history->search(new PlayQuery('wxyz', from: $day->from, until: $day->until));
```

This also works on days when the clock changes, which have 23 or 25 hours.
