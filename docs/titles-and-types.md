# Titles and types

How to read unusual titles, and how to tell songs from ads, jingles and talk.

## Titles with something extra

Titles are read as "Artist - Title". When a station adds its name or uses another order, say how it writes them:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    stationTitleFormats: [
        'deepdisco' => ['Deep Disco - {artist} - {title}'],
        'fm4' => ['{title} | FM4 Soundpark Sessions'],
        'rds' => ['Song*{title}*{artist}*{anything}'],
    ],
));
```

`{anything}` is left out. The first format that fits is used, and a title that fits none is read as usual. Without `{artist}`, the `{title}` part is still split when it is "Artist - Title". Call `$history->applyRules('deepdisco')` to use a new format for older plays too.

## Songs, ads, jingles and talk

Everything is saved with a type: song, ad, promo, jingle, talk, other or unknown. Only songs and unknown items are shown. Ask for more with `types`:

```php
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

$history->search(new PlayQuery('wxyz', types: ItemType::cases()));
```

`nowPlaying()` returns null during an ad.

Pass the source's own word for an item as `category`, and `TypeRules` works out the type:

```php
use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Config\TypeRules;
use AmpedRadio\PlaylistHistory\PlaylistHistory;

$history = new PlaylistHistory($storage, new HistoryConfig(
    typeRules: new TypeRules(
        categories: ['GOLD' => ItemType::Song, 'K7' => ItemType::Ad],
        minimumSongLength: 30.0,
        titles: ['JINGLE -*' => ItemType::Jingle, '*wxyz.example*' => ItemType::Promo],
    ),
));
```

1. Your own `titles` come first, for streams that send slogans and jingles like songs. `*` stands for any text. Be precise: `JINGLE*` also fits "Jingle Bells".
2. Then your own `categories`.
3. Then the `type` in the report, if the source is clear about it.
4. Then the default categories, such as "commercial", "promo", "jingle" and "news".
5. Then the length. An item reported as shorter than `minimumSongLength`, 30 seconds by default, is `Other`. A song that was cut short is still a song.

Use `stationTypeRules` when stations need different rules. To find categories without a rule (leave out `from` for the whole history), and to sort the history again after changing the rules:

```php
$history->categories('wxyz', from: $lastMonth); // Each category, how often it was used, and its type
$history->applyRules('wxyz');                   // Corrected plays stay as they are
```
