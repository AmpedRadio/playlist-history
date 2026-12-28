<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlainText;
use AmpedRadio\PlaylistHistory\Play\Play;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Keeps plays in a SQLite, MySQL, MariaDB or PostgreSQL database.
 *
 * Pass the connection your app already has. Create the tables once, with your own migrations:
 *
 *     foreach ($storage->schema() as $statement) {
 *         $pdo->exec($statement);
 *     }
 *
 * Times are stored in UTC. MySQL connections must use the "utf8mb4" character set.
 */
final class SqlPlayStorage implements PlayStorageInterface
{
    private const array COLUMNS = [
        'id', 'station', 'source', 'artist', 'title', 'original_artist', 'original_title', 'started_at', 'last_seen_at',
        'type', 'reported_type', 'start_is_estimated', 'ended_at', 'end_is_estimated', 'duration_ms', 'album', 'label', 'isrc', 'category',
        'source_play_id', 'source_track_id', 'song_id', 'corrected_at', 'hidden_at', 'payload',
    ];

    private const string TIME_FORMAT = 'Y-m-d H:i:s.v';

    private readonly string $driver;

    /** True while MySQL would show old rows, because your transaction began before we had the lock. */
    private bool $mayReadOldRows = false;

    /** How many `lock()` calls are inside each other. */
    private int $depth = 0;

    /**
     * @param string $prefix What the names of the tables start with.
     *
     * @throws InvalidArgumentException when the database or a setting of the connection is not supported, or the prefix is not a plain word
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $prefix = 'playlist_',
    ) {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if (! is_string($driver) || ! in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new InvalidArgumentException('Only SQLite, MySQL, MariaDB and PostgreSQL are supported.');
        }

        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION, or errors would go unnoticed.');
        }

        if ($pdo->getAttribute(PDO::ATTR_ORACLE_NULLS) !== PDO::NULL_NATURAL) {
            throw new InvalidArgumentException('Leave PDO::ATTR_ORACLE_NULLS at PDO::NULL_NATURAL, or empty text and missing values would be mixed up.');
        }

        // It becomes part of the SQL.
        if (preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $prefix) !== 1) {
            throw new InvalidArgumentException('The prefix may only have lowercase letters, digits and "_", and up to 30 of them.');
        }

        $this->driver = $driver;
    }

    /**
     * @return list<string> The SQL that creates the tables.
     */
    public function schema(): array
    {
        [$time, $payload, $options] = match ($this->driver) {
            'mysql' => ['DATETIME(3)', 'MEDIUMTEXT', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'],
            'pgsql' => ['TIMESTAMP(3)', 'TEXT', ''],
            default => ['TEXT', 'TEXT', ''],
        };

        return [
            <<<SQL
                CREATE TABLE {$this->prefix}plays (
                    id VARCHAR(36) NOT NULL PRIMARY KEY,
                    station VARCHAR(190) NOT NULL,
                    source VARCHAR(190) NOT NULL,
                    artist VARCHAR(500) NULL,
                    title VARCHAR(500) NOT NULL,
                    original_artist VARCHAR(500) NOT NULL,
                    original_title VARCHAR(500) NOT NULL,
                    started_at {$time} NOT NULL,
                    last_seen_at {$time} NOT NULL,
                    type VARCHAR(20) NOT NULL,
                    reported_type VARCHAR(20) NOT NULL,
                    start_is_estimated SMALLINT NOT NULL,
                    ended_at {$time} NULL,
                    end_is_estimated SMALLINT NOT NULL,
                    duration_ms INTEGER NULL,
                    album VARCHAR(500) NULL,
                    label VARCHAR(500) NULL,
                    isrc VARCHAR(12) NULL,
                    category VARCHAR(500) NULL,
                    source_play_id VARCHAR(190) NULL,
                    source_track_id VARCHAR(190) NULL,
                    song_id VARCHAR(190) NULL,
                    corrected_at {$time} NULL,
                    hidden_at {$time} NULL,
                    payload {$payload} NULL,
                    has_payload SMALLINT NOT NULL,
                    search_text TEXT NOT NULL
                ){$options}
                SQL,
            "CREATE INDEX {$this->prefix}plays_time ON {$this->prefix}plays (station, started_at, id)",
            "CREATE INDEX {$this->prefix}plays_source ON {$this->prefix}plays (station, source, source_play_id)",
            "CREATE INDEX {$this->prefix}plays_payload ON {$this->prefix}plays (has_payload, started_at)",
            "CREATE INDEX {$this->prefix}plays_song ON {$this->prefix}plays (song_id)",
            <<<SQL
                CREATE TABLE {$this->prefix}stations (
                    station VARCHAR(190) NOT NULL PRIMARY KEY,
                    locked_at {$time} NOT NULL
                ){$options}
                SQL,
        ];
    }

    #[Override]
    public function lock(string $station, Closure $work): mixed
    {
        // Your app may have started a transaction already. The work is then kept or undone together with yours.
        $isOwn = ! $this->pdo->inTransaction();
        // MySQL forgets the first savepoint when another gets the same name.
        $savepoint = 'playlist_history_' . ++$this->depth;
        $mayReadOldRows = $this->mayReadOldRows;

        try {
            if ($isOwn) {
                $this->pdo->beginTransaction();
            } else {
                $this->pdo->exec("SAVEPOINT {$savepoint}");
            }

            // Writing the row makes others wait for it until the transaction ends, in all of these databases.
            $this->upsert('stations', 'station', ['station' => $station, 'locked_at' => gmdate('Y-m-d H:i:s')]);
            $this->mayReadOldRows = $mayReadOldRows || (! $isOwn && $this->driver === 'mysql');
            $result = $work();

            if ($isOwn) {
                $this->pdo->commit();
            } else {
                $this->pdo->exec("RELEASE SAVEPOINT {$savepoint}");
            }

            return $result;
        } catch (Throwable $exception) {
            $this->undo($isOwn, $savepoint);

            throw $exception instanceof PDOException ? $this->failure($exception) : $exception;
        } finally {
            $this->mayReadOldRows = $mayReadOldRows;
            $this->depth--;
        }
    }

    #[Override]
    public function save(Play $play): void
    {
        $this->upsert('plays', 'id', array_combine([...self::COLUMNS, 'has_payload', 'search_text'], [
            $play->id,
            $play->station,
            $play->source,
            $play->artist,
            $play->title,
            $play->originalArtist,
            $play->originalTitle,
            $this->time($play->startedAt),
            $this->time($play->lastSeenAt),
            $play->type->value,
            $play->reportedType->value,
            (int) $play->startIsEstimated,
            $this->time($play->endedAt),
            (int) $play->endIsEstimated,
            $play->duration === null ? null : (int) round($play->duration * 1000),
            $play->album,
            $play->label,
            $play->isrc,
            $play->category,
            $play->sourcePlayId,
            $play->sourceTrackId,
            $play->songId,
            $this->time($play->correctedAt),
            $this->time($play->hiddenAt),
            $play->payload,
            (int) ($play->payload !== null),
            PlainText::from("{$play->artist} {$play->title}"),
        ]));
    }

    #[Override]
    public function find(string $id): ?Play
    {
        // It can come from a visitor, and some databases refuse such text.
        if (! mb_check_encoding($id, 'UTF-8') || str_contains($id, "\0")) {
            return null;
        }

        return array_first($this->select('id = ?', [$id]));
    }

    #[Override]
    public function findBySource(string $station, string $source, string $sourcePlayId): ?Play
    {
        return array_first($this->select('station = ? AND source = ? AND source_play_id = ?', [$station, $source, $sourcePlayId]));
    }

    #[Override]
    public function latest(string $station, ?DateTimeImmutable $at = null): ?Play
    {
        return array_first($at === null
            ? $this->select('station = ?', [$station])
            : $this->select('station = ? AND started_at <= ?', [$station, $this->time($at)]));
    }

    #[Override]
    public function next(string $station, DateTimeImmutable $after): ?Play
    {
        return array_first($this->select('station = ? AND started_at > ?', [$station, $this->time($after)], direction: 'ASC'));
    }

    #[Override]
    public function between(string $station, DateTimeImmutable $first, DateTimeImmutable $last): array
    {
        return $this->select('station = ? AND started_at >= ? AND started_at <= ?', [$station, $this->time($first), $this->time($last)], direction: 'ASC', limit: 500);
    }

    #[Override]
    public function search(PlayQuery $query): PlayPage
    {
        if ($query->types === []) {
            return new PlayPage([]);
        }

        $where = ['station = ?', 'type IN (' . implode(', ', array_fill(0, count($query->types), '?')) . ')'];
        $values = [$query->station, ...array_map(static fn(ItemType $type): string => $type->value, $query->types)];

        if (! $query->includeHidden) {
            $where[] = 'hidden_at IS NULL';
        }

        if ($query->minimumPlayTime !== null && $query->minimumPlayTime > 0.0) {
            $where[] = $this->playedAtLeast($query->minimumPlayTime);
        }

        if ($query->from !== null) {
            $where[] = 'started_at >= ?';
            $values[] = $this->time($query->from);
        }

        if ($query->until !== null) {
            $where[] = 'started_at < ?';
            $values[] = $this->time($query->until);
        }

        if ($query->olderThan !== null) {
            $last = $this->find($query->olderThan);

            if ($last?->station !== $query->station) {
                throw new InvalidArgumentException('olderThan is not a play of this station.');
            }

            $where[] = '(started_at < ? OR (started_at = ? AND id < ?))';
            array_push($values, $this->time($last->startedAt), $this->time($last->startedAt), $last->id);
        }

        $words = $query->words();

        if ($words !== []) {
            $hasWords = implode(' AND ', array_fill(0, count($words), "search_text LIKE ? ESCAPE '!'"));
            $isSong = $query->songIds === [] ? '' : ' OR (corrected_at IS NULL AND song_id IN (' . implode(', ', array_fill(0, count($query->songIds), '?')) . '))';
            $where[] = "(({$hasWords}){$isSong})";
            $patterns = array_map(static fn(string $word): string => '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word) . '%', $words);
            array_push($values, ...$patterns, ...$query->songIds);
        }

        return PlayPage::from($this->select(implode(' AND ', $where), $values, limit: $query->limit + 1), $query->limit);
    }

    #[Override]
    public function countCategories(string $station, ?DateTimeImmutable $from = null): array
    {
        $statement = $this->run(
            "SELECT category, COUNT(*) FROM {$this->prefix}plays WHERE station = ? AND category IS NOT NULL"
                . ($from === null ? '' : ' AND started_at >= ?')
                . ' GROUP BY category ORDER BY COUNT(*) DESC, category',
            $from === null ? [$station] : [$station, $this->time($from)],
        );
        $counts = [];

        while (is_array($row = $statement->fetch(PDO::FETCH_NUM))) {
            [$category, $count] = $row;

            if (is_string($category) && is_numeric($count)) {
                $counts[$category] = (int) $count;
            }
        }

        return $counts;
    }

    #[Override]
    public function forgetPayloads(DateTimeImmutable $before): int
    {
        return $this->run("UPDATE {$this->prefix}plays SET payload = NULL, has_payload = 0 WHERE has_payload = 1 AND started_at < ?", [$this->time($before)])->rowCount();
    }

    private function undo(bool $isOwn, string $savepoint): void
    {
        try {
            if ($isOwn && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            } elseif (! $isOwn) {
                $this->pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
            }
        } catch (PDOException) {
            // The database already undid everything, such as after a deadlock. The first error says more.
        }
    }

    /**
     * @param array<string, int|string|null> $row Values by column.
     */
    private function upsert(string $table, string $key, array $row): void
    {
        $columns = array_keys($row);
        $isMysql = $this->driver === 'mysql';
        $updates = array_map(
            static fn(string $column): string => $isMysql ? "{$column} = VALUES({$column})" : "{$column} = excluded.{$column}",
            array_filter($columns, static fn(string $column): bool => $column !== $key),
        );

        $this->run(
            "INSERT INTO {$this->prefix}{$table} (" . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ') '
                . ($isMysql ? 'ON DUPLICATE KEY UPDATE ' : "ON CONFLICT ({$key}) DO UPDATE SET ") . implode(', ', $updates),
            array_values($row),
        );
    }

    /**
     * @param list<int|string|null> $values
     * @param 'ASC'|'DESC' $direction
     *
     * @return list<Play>
     */
    private function select(string $where, array $values, string $direction = 'DESC', int $limit = 1): array
    {
        // PostgreSQL writes times the way the connection is set to, such as "27/12/2026".
        $columns = implode(', ', array_map(
            fn(string $column): string => $this->driver === 'pgsql' && str_ends_with($column, '_at') ? "to_char({$column}, 'YYYY-MM-DD HH24:MI:SS.MS')" : $column,
            self::COLUMNS,
        ));
        $lock = $this->mayReadOldRows ? ' FOR UPDATE' : '';
        $statement = $this->run(
            "SELECT {$columns} FROM {$this->prefix}plays WHERE {$where} ORDER BY started_at {$direction}, id {$direction} LIMIT {$limit}{$lock}",
            $values,
        );

        $plays = [];

        while (is_array($row = $statement->fetch(PDO::FETCH_NUM))) {
            $plays[] = $this->play($row);
        }

        return $plays;
    }

    /**
     * @param list<int|string|null> $values
     */
    private function run(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement;
        } catch (PDOException $exception) {
            throw $this->failure($exception);
        }
    }

    private function failure(PDOException $exception): StorageException
    {
        return new StorageException("The database could not do this: {$exception->getMessage()}", previous: $exception);
    }

    /**
     * @param array<mixed> $values In the order of the columns.
     */
    private function play(array $values): Play
    {
        $row = array_map(
            static fn(mixed $value): ?string => is_scalar($value) ? (string) $value : null,
            array_combine(self::COLUMNS, $values),
        );
        $read = static fn(string $column): string => $row[$column] ?? throw new StorageException("The column {$column} is empty.");
        $time = static fn(string $column): ?DateTimeImmutable => $row[$column] === null ? null : new DateTimeImmutable($row[$column], new DateTimeZone('UTC'));

        return new Play(
            id: $read('id'),
            station: $read('station'),
            source: $read('source'),
            artist: $row['artist'],
            title: $read('title'),
            originalArtist: $read('original_artist'),
            originalTitle: $read('original_title'),
            startedAt: new DateTimeImmutable($read('started_at'), new DateTimeZone('UTC')),
            lastSeenAt: new DateTimeImmutable($read('last_seen_at'), new DateTimeZone('UTC')),
            type: ItemType::tryFrom($read('type')) ?? ItemType::Unknown,
            reportedType: ItemType::tryFrom($read('reported_type')) ?? ItemType::Unknown,
            startIsEstimated: $read('start_is_estimated') === '1',
            endedAt: $time('ended_at'),
            endIsEstimated: $read('end_is_estimated') === '1',
            duration: $row['duration_ms'] === null ? null : (int) $row['duration_ms'] / 1000,
            album: $row['album'],
            label: $row['label'],
            isrc: $row['isrc'],
            category: $row['category'],
            sourcePlayId: $row['source_play_id'],
            sourceTrackId: $row['source_track_id'],
            songId: $row['song_id'],
            correctedAt: $time('corrected_at'),
            hiddenAt: $time('hidden_at'),
            payload: $row['payload'],
        );
    }

    /**
     * Only for what listeners get to see. A jingle is short by nature, and what is playing now has no end yet.
     */
    private function playedAtLeast(float $seconds): string
    {
        $milliseconds = match ($this->driver) {
            'mysql' => 'TIMESTAMPDIFF(MICROSECOND, started_at, ended_at) / 1000',
            'pgsql' => 'EXTRACT(EPOCH FROM (ended_at - started_at)) * 1000',
            default => 'ROUND((julianday(ended_at) - julianday(started_at)) * 86400000)',
        };
        $types = implode(', ', array_map(static fn(ItemType $type): string => "'{$type->value}'", ItemType::PUBLIC));

        return sprintf('(ended_at IS NULL OR type NOT IN (%s) OR %s >= %d)', $types, $milliseconds, (int) round($seconds * 1000));
    }

    /**
     * @return ($time is null ? null : string)
     */
    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format(self::TIME_FORMAT);
    }
}
