<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayPage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use Closure;
use DateTimeImmutable;
use Override;

/**
 * Counts how often it is searched.
 */
final class CountingPlayStorage implements PlayStorageInterface
{
    public int $searches = 0;

    public function __construct(
        private readonly MemoryPlayStorage $storage = new MemoryPlayStorage(),
    ) {}

    #[Override]
    public function lock(string $station, Closure $work): mixed
    {
        return $this->storage->lock($station, $work);
    }

    #[Override]
    public function save(Play $play): void
    {
        $this->storage->save($play);
    }

    #[Override]
    public function find(string $id): ?Play
    {
        return $this->storage->find($id);
    }

    #[Override]
    public function findBySource(string $station, string $source, string $sourcePlayId): ?Play
    {
        return $this->storage->findBySource($station, $source, $sourcePlayId);
    }

    #[Override]
    public function latest(string $station, ?DateTimeImmutable $at = null): ?Play
    {
        return $this->storage->latest($station, $at);
    }

    #[Override]
    public function next(string $station, DateTimeImmutable $after): ?Play
    {
        return $this->storage->next($station, $after);
    }

    #[Override]
    public function between(string $station, DateTimeImmutable $first, DateTimeImmutable $last): array
    {
        return $this->storage->between($station, $first, $last);
    }

    #[Override]
    public function search(PlayQuery $query): PlayPage
    {
        $this->searches++;

        return $this->storage->search($query);
    }

    #[Override]
    public function countCategories(string $station, ?DateTimeImmutable $from = null): array
    {
        return $this->storage->countCategories($station, $from);
    }

    #[Override]
    public function forgetPayloads(DateTimeImmutable $before): int
    {
        return $this->storage->forgetPayloads($before);
    }
}
