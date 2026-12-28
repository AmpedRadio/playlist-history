<?php

declare(strict_types=1);

/*
 * Asks what is playing every 15 seconds, for a minute. Let cron start this every minute.
 *
 * To ask only once: php collect.php --once
 */

use AmpedRadio\PlaylistHistory\Exception\PlaylistHistoryExceptionInterface;
use AmpedRadio\PlaylistHistory\Receiver\PlayReceiver;

require __DIR__ . '/Station.php';

$lock = fopen(Station::DATA . '/collect.lock', 'c');

if ($lock === false) {
    throw new RuntimeException('The lock file could not be opened. Run install.php first.');
}

if (! flock($lock, LOCK_EX | LOCK_NB)) {
    exit; // The last one is still busy.
}

$receiver = new PlayReceiver(new Station()->history);
$source = Station::source();
$times = in_array('--once', $argv ?? [], true) ? 1 : 4;

for ($time = 1; $time <= $times; $time++) {
    try {
        foreach ($receiver->poll(Station::ID, $source) as $recorded) {
            echo "New: {$recorded->play->artist} - {$recorded->play->title}\n";
        }
    } catch (PlaylistHistoryExceptionInterface $exception) {
        // The service may be back the next time.
        fwrite(STDERR, date('c') . " {$exception->getMessage()}\n");
    }

    if ($time < $times) {
        sleep(15);
    }
}
