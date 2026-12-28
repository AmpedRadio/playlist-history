<?php

declare(strict_types=1);

/*
 * Creates the database. Run this once: php install.php
 */

use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;

require __DIR__ . '/Station.php';

if (! is_dir(Station::DATA) && ! mkdir(Station::DATA, 0o770)) {
    throw new RuntimeException('The data folder could not be created.');
}

$pdo = new Station()->pdo;

if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    // Lets visitors read while a song is being saved.
    $pdo->exec('PRAGMA journal_mode = WAL');
}

foreach ([...new SqlPlayStorage($pdo)->schema(), ...new SqlSongStorage($pdo)->schema()] as $statement) {
    $pdo->exec($statement);
}

echo "The database is ready.\n";
