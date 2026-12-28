<?php

declare(strict_types=1);

/*
 * Finds the album, artwork and links of new songs. Let cron start this every minute.
 */

require __DIR__ . '/Station.php';

$lock = fopen(Station::DATA . '/look-up.lock', 'c');

if ($lock === false) {
    throw new RuntimeException('The lock file could not be opened. Run install.php first.');
}

if (! flock($lock, LOCK_EX | LOCK_NB)) {
    exit; // The last one is still busy.
}

$station = new Station();
$station->songs->lookUpDue();
$station->history->cleanUp();
