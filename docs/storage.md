# Storage

`SqlPlayStorage` keeps plays in a SQLite, MySQL, MariaDB or PostgreSQL database. MySQL and MariaDB connections need `charset=utf8mb4`.

## Tables

Create them once, in a migration:

```php
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;

$storage = new SqlPlayStorage($pdo);

foreach ($storage->schema() as $statement) {
    $pdo->exec($statement);
}
```

## Your own transactions

When your app has its own transaction open, the history joins it, and is kept or undone together with your work.

MariaDB may then throw a `StorageException` when another process saved something in between. Start your transaction again.

## Your own storage

Implement `PlayStorageInterface`, and extend `PlayStorageTestCase` in your tests to check it. `MemoryPlayStorage` keeps plays only while PHP runs, which is useful in tests.
