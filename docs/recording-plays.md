# Recording plays

## From a service

`PlayReceiver` records what a service says, along with anything that was missed since the last time:

```php
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;
use AmpedRadio\PlaylistHistory\Source\AzuraCastReader;
use AmpedRadio\PlaylistHistory\Source\RadioCoSource;

$receiver = new PlayReceiver($history);

// A service that sends a message when something changes
$receiver->receive(new AzuraCastReader()->read('wxyz', $requestBody));

// A service that has to be asked, about every 15 seconds
$receiver->poll('wxyz', new RadioCoSource('s7ee52dd88'));
```

[Sources](README.md) has a page for each one, with how to set it up, what its messages look like and what is read from them. To add your own, implement `MessageReaderInterface` or `SourceInterface`.

## From anywhere else

```php
use AmpedRadio\PlaylistHistory\Play\PlayReport;

$recorded = $history->record(new PlayReport(
    station: 'wxyz',
    source: 'icecast',
    title: 'Santana - Smooth',
));

$recorded->isNew; // False when this only extended the last play
$recorded->play;  // With the artist and title split
```

A report can say more, such as `artist`, `type`, `startedAt`, `duration`, `album`, `isrc` and the source's own IDs. The more it says, the better the history.

## What counts as a new play

Report as often as you like. A report with the same artist and title as the last play extends it, and fills in details that were missing. It is a new play when:

- the source gives it another `sourcePlayId`,
- it started more than `startTolerance` (60 seconds) later, by the source's own times, or
- nothing was heard about it for `quietAfter` (15 minutes), counted from its end when the length is known.

Several sources can report the same station. One that runs behind, as streams do, may still name the last song for up to `startTolerance` after the next one started.

Reports may be late. When you read a history list, set `isPast: true` and pass `startedAt`, and each play goes in its place. Record the newest item first. A past item without a usable start, such as one in the future, throws an `UnusableTimeException`. `PlayReceiver` does all of this for you, and skips such items.

## Several sources for one station

By default all sources count the same. When one is better, such as the studio's software, and another is a backup, say so:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    sourceRanking: ['rivendell', 'stream'],                // The best first
    stationSourceRankings: ['wxyz' => ['zetta', 'triton']], // Another one for some stations
));
```

- While the best source works, the others only fill in an album, label or ISRC that is missing. What they call an item, its times, its kind, and slogans that only they show, are not saved.
- When it goes silent, the next one takes over. That is `backupAfter` (2 minutes) after the last item should have ended. When the best source never says how long items are, and names each only once, it takes `quietAfter`.
- When it returns, or sends its history later, its names and times replace those of the backup. An item is taken for the same one when both started within `startTolerance`. Slogans that a backup saved in the middle of a song stay, and you can hide those.
- What you corrected or hid stays that way.

Use the names in `$play->source`. [This table](README.md) has those of the sources in this package. Sources that are not in the list come last.

## Original messages

Pass the whole message as `payload` to be able to read it again later. Messages of more than 250,000 bytes are not kept. Call `$history->cleanUp()` once a day to remove those older than `payloadDays`, which is 30 by default.
