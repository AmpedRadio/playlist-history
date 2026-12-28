<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\Play;
use Closure;
use DateTimeImmutable;

/**
 * Saves plays and finds them again.
 *
 * Implement this to keep the history somewhere else. A storage makes no decisions of its own. PlaylistHistory
 * decides what is a new play and when it ended. Extend PlayStorageTestCase to check that yours works.
 *
 * Plays are ordered by when they started, and then by ID. Hidden plays are only left out by `search()`.
 */
interface PlayStorageInterface
{
    /**
     * Does some work while nothing else can do the same for this station.
     *
     * Two messages about one song can arrive at the same moment. Without this, both would find that the song is not
     * there yet, and both would add it. When the work fails, nothing it saved may be kept.
     *
     * @template TResult
     *
     * @param Closure(): TResult $work
     *
     * @return TResult
     *
     * @throws StorageException
     */
    public function lock(string $station, Closure $work): mixed;

    /**
     * Adds a play, or replaces the one with the same ID.
     *
     * @throws StorageException
     */
    public function save(Play $play): void;

    /**
     * @throws StorageException
     */
    public function find(string $id): ?Play;

    /**
     * The newest play with the source's own ID for it.
     *
     * @throws StorageException
     */
    public function findBySource(string $station, string $source, string $sourcePlayId): ?Play;

    /**
     * The newest play, or the newest that had started by the given time.
     *
     * @throws StorageException
     */
    public function latest(string $station, ?DateTimeImmutable $at = null): ?Play;

    /**
     * The first play that started after the given time.
     *
     * @throws StorageException
     */
    public function next(string $station, DateTimeImmutable $after): ?Play;

    /**
     * The plays that started from the first time up to and including the last, the oldest first. At most 500.
     *
     * @return list<Play>
     *
     * @throws StorageException
     */
    public function between(string $station, DateTimeImmutable $first, DateTimeImmutable $last): array;

    /**
     * With a text, a play is found when its names have all of the words, or when it was not corrected and its song is
     * one of the `songIds`. Without a text, those make no difference.
     *
     * @throws InvalidArgumentException when `olderThan` is not a play of this station
     * @throws StorageException
     */
    public function search(PlayQuery $query): PlayPage;

    /**
     * Counts the categories of all plays, hidden ones too, or only of those that started at the given time or later.
     *
     * @return array<int> How many plays had each category, by category, most used first. Those without one are left out.
     *
     * @throws StorageException
     */
    public function countCategories(string $station, ?DateTimeImmutable $from = null): array;

    /**
     * Removes the original messages of plays that started before the given time.
     *
     * @return int How many were removed.
     *
     * @throws StorageException
     */
    public function forgetPayloads(DateTimeImmutable $before): int;
}
