<?php

declare(strict_types=1);

/*
 * Reports ten songs at a given moment, and prints how many were new. Several of these run at the same time in
 * SqlPlayStorageTestCase.
 */

use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;

require __DIR__ . '/../vendor/autoload.php';

[, $start, $dsn, $user, $password] = $argv ?? [];
$history = new PlaylistHistory(new SqlPlayStorage(new PDO($dsn, $user, $password), 'test_'));
$new = 0;
usleep(max(0, (int) (((float) $start - microtime(true)) * 1_000_000)));

for ($number = 0; $number < 10; $number++) {
    $startedAt = new DateTimeImmutable('2026-12-27 12:00:00 UTC')->modify("-{$number} hours");
    $new += (int) $history->record(new PlayReport('wxyz', 'test', "Artist - Song {$number}", startedAt: $startedAt))->isNew;
}

echo $new;
