<?php

declare(strict_types=1);

/*
 * What is playing now, and every song of one day.
 */

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;

require __DIR__ . '/../Station.php';

/**
 * Names come from outside, so everything goes through this before it is shown.
 */
function escape(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE);
}

$history = new Station()->history;
$local = $history->localTime(Station::ID);
$today = $local->of(new DateTimeImmutable())->format('Y-m-d');
$date = $_GET['date'] ?? $today;

try {
    $day = $local->day(is_string($date) ? $date : '');
} catch (InvalidArgumentException) {
    http_response_code(404);
    exit('There is no such day.');
}

$shownDay = $local->of($day->from);
$page = $history->search(new PlayQuery(Station::ID, from: $day->from, until: $day->until, limit: 500));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape(Station::NAME) ?></title>
    <style>
        body { font: 1rem/1.5 system-ui, sans-serif; max-width: 40rem; margin: 2rem auto; padding: 0 1rem; }
        [data-now-playing] { display: flex; flex-wrap: wrap; gap: .25rem 1rem; align-items: center; min-height: 120px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .5rem; text-align: left; border-bottom: 1px solid #ddd; }
        nav { display: flex; justify-content: space-between; margin: 1rem 0; }
    </style>
    <script src="now-playing.js" defer></script>
</head>
<body>
    <h1><?= escape(Station::NAME) ?></h1>

    <h2>Now playing</h2>
    <div data-now-playing aria-live="polite"></div>

    <h2>Songs on <?= $shownDay->format('F j, Y') ?></h2>
    <nav>
        <a href="?date=<?= $shownDay->modify('-1 day')->format('Y-m-d') ?>">Day before</a>
        <?php if ($shownDay->format('Y-m-d') < $today) { ?>
            <a href="?date=<?= $shownDay->modify('+1 day')->format('Y-m-d') ?>">Day after</a>
        <?php } ?>
    </nav>

    <?php if ($page->plays === []) { ?>
        <p>No songs were saved on this day.</p>
    <?php } else { ?>
        <table>
            <thead><tr><th>Time</th><th>Artist</th><th>Title</th></tr></thead>
            <tbody>
                <?php foreach ($history->details($page->plays) as $details) { ?>
                    <tr>
                        <td><?= $local->of($details->play->startedAt)->format('g:i A') ?></td>
                        <td><?= escape($details->artist) ?></td>
                        <td><?= escape($details->title) ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    <?php } ?>
</body>
</html>
