<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Storage;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\PlainText;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use Closure;
use DateTimeImmutable;
use Override;
use Throwable;

/**
 * Keeps plays only until PHP ends. For tests, and for trying things out.
 */
final class MemoryPlayStorage implements PlayStorageInterface
{
    /** @var array<string, Play> By ID. */
    private array $plays = [];

    #[Override]
    public function lock(string $station, Closure $work): mixed
    {
        $before = $this->plays;

        try {
            return $work();
        } catch (Throwable $exception) {
            $this->plays = $before;

            throw $exception;
        }
    }

    #[Override]
    public function save(Play $play): void
    {
        $this->plays[$play->id] = $play;
    }

    #[Override]
    public function find(string $id): ?Play
    {
        return $this->plays[$id] ?? null;
    }

    #[Override]
    public function findBySource(string $station, string $source, string $sourcePlayId): ?Play
    {
        return array_first($this->newestFirst($station, static fn(Play $play): bool => $play->source === $source && $play->sourcePlayId === $sourcePlayId));
    }

    #[Override]
    public function latest(string $station, ?DateTimeImmutable $at = null): ?Play
    {
        return array_first($this->newestFirst($station, static fn(Play $play): bool => $at === null || $play->startedAt <= $at));
    }

    #[Override]
    public function next(string $station, DateTimeImmutable $after): ?Play
    {
        return array_last($this->newestFirst($station, static fn(Play $play): bool => $play->startedAt > $after));
    }

    #[Override]
    public function between(string $station, DateTimeImmutable $first, DateTimeImmutable $last): array
    {
        return array_slice(array_reverse($this->newestFirst($station, static fn(Play $play): bool => $play->startedAt >= $first && $play->startedAt <= $last)), 0, 500);
    }

    #[Override]
    public function search(PlayQuery $query): PlayPage
    {
        $last = $query->olderThan === null ? null : $this->find($query->olderThan);

        if ($query->olderThan !== null && $last?->station !== $query->station) {
            throw new InvalidArgumentException('olderThan is not a play of this station.');
        }

        $words = $query->words();
        $plays = $this->newestFirst($query->station, static fn(Play $play): bool => in_array($play->type, $query->types, true)
            && ($query->includeHidden || $play->hiddenAt === null)
            && ! ($query->minimumPlayTime !== null
                && $play->endedAt !== null
                && in_array($play->type, ItemType::PUBLIC, true)
                && UtcTime::between($play->startedAt, $play->endedAt) < $query->minimumPlayTime)
            && ($query->from === null || $play->startedAt >= $query->from)
            && ($query->until === null || $play->startedAt < $query->until)
            && ($last === null || [$play->startedAt, $play->id] < [$last->startedAt, $last->id])
            && (array_all($words, static fn(string $word): bool => str_contains(PlainText::from("{$play->artist} {$play->title}"), $word))
                || ($play->correctedAt === null && in_array($play->songId, $query->songIds, true))));

        return PlayPage::from($plays, $query->limit);
    }

    #[Override]
    public function countCategories(string $station, ?DateTimeImmutable $from = null): array
    {
        $plays = $this->newestFirst($station, static fn(Play $play): bool => $play->category !== null && ($from === null || $play->startedAt >= $from));
        $counts = array_count_values(array_map(static fn(Play $play): string => $play->category ?? '', $plays));
        ksort($counts, SORT_STRING);
        arsort($counts);

        return $counts;
    }

    #[Override]
    public function forgetPayloads(DateTimeImmutable $before): int
    {
        $old = array_filter($this->plays, static fn(Play $play): bool => $play->payload !== null && $play->startedAt < $before);

        foreach ($old as $play) {
            $this->save($play->withoutPayload());
        }

        return count($old);
    }

    /**
     * @param Closure(Play): bool $filter
     *
     * @return list<Play>
     */
    private function newestFirst(string $station, Closure $filter): array
    {
        $plays = array_values(array_filter($this->plays, static fn(Play $play): bool => $play->station === $station && $filter($play)));
        usort($plays, static fn(Play $a, Play $b): int => [$b->startedAt, $b->id] <=> [$a->startedAt, $a->id]);

        return $plays;
    }
}
