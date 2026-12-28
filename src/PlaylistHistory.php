<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\PlayNotFoundException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayMatcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\Play\UsedCategory;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Storage\PlayPage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use Closure;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Records what stations play, and shows what is playing now and what was played before.
 *
 * This is the class to start with:
 *
 *     $history = new PlaylistHistory(new SqlPlayStorage($pdo));
 *     $history->record(new PlayReport(station: 'wxyz', source: 'icecast', title: 'Santana - Smooth'));
 *     $history->nowPlaying('wxyz');
 *
 * Report the same item as often as you like. It only becomes a new play when it really is one.
 */
final readonly class PlaylistHistory
{
    private PlayMatcher $matcher;

    public function __construct(
        private PlayStorageInterface $storage,
        private HistoryConfig $config = new HistoryConfig(),
        private ClockInterface $clock = new SystemClock(),
    ) {
        $this->matcher = new PlayMatcher($config);
    }

    /**
     * Adds a play, or extends the one that this report is about.
     *
     * Reports may arrive late or out of order, as long as they say when the item started.
     *
     * @throws StorageException
     */
    public function record(PlayReport $report): RecordedPlay
    {
        return $this->storage->lock($report->station, function () use ($report): RecordedPlay {
            $now = $this->now();
            // A start in the future is a wrong clock or time zone.
            $startedAt = $report->startedAt !== null && $report->startedAt <= UtcTime::add($now, $this->config->startTolerance) ? $report->startedAt : null;
            $previous = $this->storage->latest($report->station, $startedAt);
            $next = $startedAt === null ? null : $this->storage->next($report->station, $startedAt);
            $known = $this->known($report, $startedAt, $now, $previous, $next);

            return $known === null
                ? new RecordedPlay($this->add($report, $startedAt, $now, $previous, $next), isNew: true)
                : new RecordedPlay($this->extend($known, $report, $startedAt, $now, $previous, $next), isNew: false);
        });
    }

    /**
     * Ends what is playing, for sources that say when an item or the whole station stops.
     *
     * @return Play|null Null when nothing was playing.
     *
     * @throws StorageException
     */
    public function stop(string $station, ?DateTimeImmutable $at = null): ?Play
    {
        return $this->storage->lock($station, function () use ($station, $at): ?Play {
            $play = $this->storage->latest($station);

            if ($play === null || $play->endedAt !== null) {
                return null;
            }

            $play = $play->endingAt(UtcTime::latest($play->startedAt, UtcTime::from($at ?? $this->now())), isEstimated: false);
            $this->storage->save($play);

            return $play;
        });
    }

    /**
     * What is playing at this moment, or null when nothing is, or when it is an ad or another type you did not ask for.
     *
     * @param list<ItemType> $types
     *
     * @throws StorageException
     */
    public function nowPlaying(string $station, array $types = ItemType::PUBLIC): ?Play
    {
        $play = $this->storage->latest($station);
        $now = $this->now();

        return $play === null
            || $play->hiddenAt !== null
            || ! in_array($play->type, $types, true)
            || ($play->endedAt !== null && $play->endedAt <= $now)
            || $this->matcher->isQuiet($play, $now) ? null : $play;
    }

    /**
     * The newest songs, including the one that is playing.
     *
     * @return list<Play>
     *
     * @throws StorageException
     */
    public function recent(string $station, int $limit = 20): array
    {
        return $this->search(new PlayQuery($station, limit: $limit))->plays;
    }

    /**
     * @throws StorageException
     */
    public function search(PlayQuery $query): PlayPage
    {
        return $this->storage->search($query);
    }

    /**
     * Corrects a play by hand. Sources can no longer change its details afterwards.
     *
     * Leave out what should stay the same. Empty text removes a value, except for the title.
     *
     * @throws PlayNotFoundException
     * @throws StorageException
     */
    public function correct(
        string $id,
        ?string $artist = null,
        ?string $title = null,
        ?string $album = null,
        ?string $label = null,
        ?ItemType $type = null,
    ): Play {
        return $this->change($id, fn(Play $play): Play => $play->correctedAt($this->now(), $artist, $title, $album, $label, $type));
    }

    /**
     * Leaves a play out of the history. It is kept, so that it can be restored and is not added again.
     *
     * @throws PlayNotFoundException
     * @throws StorageException
     */
    public function hide(string $id): Play
    {
        return $this->change($id, fn(Play $play): Play => $play->hiddenAt($this->now()));
    }

    /**
     * @throws PlayNotFoundException
     * @throws StorageException
     */
    public function restore(string $id): Play
    {
        return $this->change($id, static fn(Play $play): Play => $play->hiddenAt(null));
    }

    /**
     * The categories that sources have sent, most used first, to see which ones still need a rule.
     *
     * @param DateTimeImmutable $from Look at plays that started at this time or later.
     *
     * @return list<UsedCategory>
     *
     * @throws StorageException
     */
    public function categories(string $station, DateTimeImmutable $from): array
    {
        $rules = $this->config->typeRulesFor($station);
        $used = [];

        foreach ($this->storage->countCategories($station, UtcTime::from($from)) as $category => $plays) {
            $used[] = new UsedCategory((string) $category, $plays, $rules->typeOfCategory((string) $category));
        }

        return $used;
    }

    /**
     * Applies your TypeRules to plays that are already in the history. Call this after changing the rules.
     *
     * Plays that were corrected by hand stay as they are.
     *
     * @param DateTimeImmutable|null $from Only plays that started at this time or later.
     *
     * @return int How many plays got another type.
     *
     * @throws StorageException
     */
    public function applyTypeRules(string $station, ?DateTimeImmutable $from = null): int
    {
        $rules = $this->config->typeRulesFor($station);
        $changed = 0;
        $olderThan = null;

        do {
            // One page at a time, so that new reports do not have to wait for all of it.
            [$olderThan, $count] = $this->storage->lock($station, function () use ($station, $from, $rules, $olderThan): array {
                $page = $this->storage->search(new PlayQuery($station, from: $from, types: ItemType::cases(), includeHidden: true, limit: 500, olderThan: $olderThan));
                $count = 0;

                foreach ($page->plays as $play) {
                    $sorted = $play->sortedBy($rules);

                    if ($sorted->type !== $play->type) {
                        $this->storage->save($sorted);
                        $count++;
                    }
                }

                return [$page->next, $count];
            });
            $changed += $count;
        } while ($olderThan !== null);

        return $changed;
    }

    /**
     * Removes original messages that are older than `payloadDays`. Call this once a day.
     *
     * @return int How many were removed.
     *
     * @throws StorageException
     */
    public function cleanUp(): int
    {
        return $this->storage->forgetPayloads($this->now()->modify("-{$this->config->payloadDays} days"));
    }

    private function known(PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $previous, ?Play $next): ?Play
    {
        if ($report->sourcePlayId !== null) {
            $play = $this->storage->findBySource($report->station, $report->source, $report->sourcePlayId);

            if ($play !== null && $this->matcher->isRecent($play, $startedAt, $now)) {
                return $play;
            }
        }

        return array_find([$previous, $next], fn(?Play $play): bool => $play !== null && $this->matcher->isSame($play, $report, $startedAt, $now))
            ?? ($startedAt === null ? $this->knownFromBehind($report, $now, $previous) : null);
    }

    /**
     * A stream runs behind the studio, so it can still name the last song after another source reported the next one.
     */
    private function knownFromBehind(PlayReport $report, DateTimeImmutable $now, ?Play $latest): ?Play
    {
        $play = $latest;

        while ($play !== null && $play->source !== $report->source && UtcTime::between($play->startedAt, $now) <= $this->config->startTolerance) {
            $play = $this->storage->latest($report->station, UtcTime::add($play->startedAt, -0.001));

            if ($play !== null && $this->matcher->isSame($play, $report, null, $now)) {
                return $play;
            }
        }

        return null;
    }

    private function add(PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $previous, ?Play $next): Play
    {
        // Another source's clock may be ahead of ours, and this one still comes after it.
        $start = $startedAt ?? ($previous !== null && $previous->startedAt >= $now ? UtcTime::add($previous->startedAt, 0.001) : $now);
        $play = new Play(
            id: $this->newId($now),
            station: $report->station,
            source: $report->source,
            artist: $report->artist,
            title: $report->title,
            originalArtist: $report->originalArtist,
            originalTitle: $report->originalTitle,
            startedAt: $start,
            lastSeenAt: $start,
            reportedType: $report->type,
            startIsEstimated: $startedAt === null,
            duration: $report->duration,
            album: $report->album,
            label: $report->label,
            isrc: $report->isrc,
            category: $report->category,
            sourcePlayId: $report->sourcePlayId,
            sourceTrackId: $report->sourceTrackId,
            payload: $report->payload,
        )->sortedBy($this->config->typeRulesFor($report->station));

        if ($this->isPlaying($report, $next) && ! $this->matcher->isStuck($play, $now)) {
            $play = $play->seenAt($now);
        }

        if ($previous !== null && ($previous->endedAt === null || ($previous->endIsEstimated && $previous->endedAt > $start))) {
            $this->storage->save($this->endBefore($previous, $start));
        }

        $play = $this->withReportedEnd($play, $report);

        if ($play->endedAt === null && $next !== null) {
            $play = $this->endBefore($play, $next->startedAt);
        }

        $this->storage->save($play);

        return $play;
    }

    private function extend(Play $play, PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $previous, ?Play $next): Play
    {
        $extended = $play->withDetailsFrom($report)->sortedBy($this->config->typeRulesFor($play->station));

        if ($this->isPlaying($report, $play->id === $next?->id ? null : $next) && $this->storage->latest($play->station)?->id === $play->id) {
            // The source stopped for a moment, and went on with the same item.
            if ($play->endedAt !== null && $play->source === $report->source && $report->endedAt === null) {
                $extended = $extended->continuing();
            }

            if ($extended->endedAt === null && ! $this->matcher->isStuck($extended, $now)) {
                $extended = $extended->seenAt($now);
            }
        }

        // It was first noticed while it was already playing, and now a source says when it really started.
        if ($startedAt !== null && $play->startIsEstimated && $play->id === $next?->id) {
            $extended = $extended->startingAt($startedAt);

            if ($previous !== null && $previous->endIsEstimated && $previous->endedAt > $startedAt) {
                $this->storage->save($this->endBefore($previous, $startedAt));
            }
        }

        $extended = $this->withReportedEnd($extended, $report);
        $this->storage->save($extended);

        return $extended;
    }

    private function isPlaying(PlayReport $report, ?Play $next): bool
    {
        return ! $report->isPast && $next === null;
    }

    private function withReportedEnd(Play $play, PlayReport $report): Play
    {
        $isUseful = $report->endedAt !== null && $report->endedAt > $play->startedAt && ($play->endedAt === null || $play->endIsEstimated);

        return $isUseful ? $play->endingAt($report->endedAt, isEstimated: false) : $play;
    }

    /**
     * Ends a play when the next one starts, or by its own length when nothing was heard for a while in between.
     */
    private function endBefore(Play $play, DateTimeImmutable $nextStart): Play
    {
        $expectedEnd = $play->expectedEnd();
        $end = $expectedEnd === null ? $nextStart : UtcTime::latest($expectedEnd, $play->lastSeenAt);
        $hasGap = UtcTime::between($end, $nextStart) > $this->config->startTolerance;

        return $play->endingAt($hasGap ? $end : $nextStart, isEstimated: true);
    }

    /**
     * @param Closure(Play): Play $change
     */
    private function change(string $id, Closure $change): Play
    {
        $station = $this->storage->find($id)->station ?? throw new PlayNotFoundException("There is no play with ID {$id}.");

        return $this->storage->lock($station, function () use ($id, $change): Play {
            // A source may have changed it while we waited.
            $play = $this->storage->find($id) ?? throw new PlayNotFoundException("There is no play with ID {$id}.");
            $play = $change($play);
            $this->storage->save($play);

            return $play;
        });
    }

    private function now(): DateTimeImmutable
    {
        return UtcTime::from($this->clock->now());
    }

    /**
     * A version 7 UUID. It starts with the time, so that new IDs sort after old ones.
     */
    private function newId(DateTimeImmutable $now): string
    {
        $random = random_bytes(10);
        $random[0] = chr(ord($random[0]) & 0x0F | 0x70);
        $random[2] = chr(ord($random[2]) & 0x3F | 0x80);
        $hex = str_pad(dechex((int) $now->format('Uv')), 12, '0', STR_PAD_LEFT) . bin2hex($random);

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }
}
