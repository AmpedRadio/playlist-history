# Correcting plays

```php
use AmpedRadio\PlaylistHistory\Play\ItemType;

$history->correct($id, artist: 'Santana', type: ItemType::Song);
$history->hide($id);
$history->restore($id);
```

Sources cannot change the details of a corrected play. `originalArtist` and `originalTitle` always have what the source sent. `$history->find($id)` gives you one play, also when it is hidden.
