<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\PlayNotFoundException;
use AmpedRadio\PlaylistHistory\Exception\StorageException;
use AmpedRadio\PlaylistHistory\Exception\UnusableTimeException;
use AmpedRadio\PlaylistHistory\Play\ItemType;
use AmpedRadio\PlaylistHistory\Play\LocalTime;
use AmpedRadio\PlaylistHistory\Play\Play;
use AmpedRadio\PlaylistHistory\Play\PlayDetails;
use AmpedRadio\PlaylistHistory\Play\PlayMatcher;
use AmpedRadio\PlaylistHistory\Play\PlayReport;
use AmpedRadio\PlaylistHistory\Play\RecordedPlay;
use AmpedRadio\PlaylistHistory\Play\StationId;
use AmpedRadio\PlaylistHistory\Play\UsedCategory;
use AmpedRadio\PlaylistHistory\Play\UtcTime;
use AmpedRadio\PlaylistHistory\Storage\PlayPage;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use AmpedRadio\SongLibrary\Exception\SongLibraryExceptionInterface;
use AmpedRadio\SongLibrary\Song\Song;
use AmpedRadio\SongLibrary\Song\SongReport;
use AmpedRadio\SongLibrary\SongLibrary;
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
 *
 * With a song library, every play is linked to its song, and `details()` fills in the album, artwork and links.
 */
final readonly class PlaylistHistory
{
    /** Original messages can be large, so this is less than a search allows. */
    private const int PAGE = 100;

    /** Items with the same start. More than a few come from a broken or hostile source. */
    private const int MOST_AT_ONCE = 20;

    private PlayMatcher $matcher;

    /**
     * @param SongLibrary|null $songs From the ampedradio/song-library package, to know more about each song.
     */
    public function __construct(
        private PlayStorageInterface $storage,
        private HistoryConfig $config = new HistoryConfig(),
        private ClockInterface $clock = new SystemClock(),
        private ?SongLibrary $songs = null,
    ) {
        $this->matcher = new PlayMatcher($config);
    }

    /**
     * Adds a play, or extends the one that this report is about.
     *
     * Reports may arrive late or out of order, as long as they say when the item started.
     *
     * With a source ranking, a source that is not the best can be ignored. You then get the better source's play.
     *
     * The play is saved before the song library is used. If that fails, the next report or `linkSongs()` tries again.
     *
     * @throws UnusableTimeException when a past item has no start time, or one in the future, or too many items have the same start
     * @throws StorageException
     */
    public function record(PlayReport $report): RecordedPlay
    {
        $recorded = $this->storage->lock($report->station, function () use ($report): RecordedPlay {
            $now = $this->now();
            // A start in the future is a wrong clock or time zone.
            $startedAt = $report->startedAt !== null && $report->startedAt <= UtcTime::add($now, $this->config->startTolerance) ? $report->startedAt : null;

            if ($startedAt === null && $report->isPast) {
                throw new UnusableTimeException("\"{$report->originalTitle}\" is a past item, but has no start time or one in the future.");
            }

            $previous = $this->storage->latest($report->station, $startedAt);
            $next = $startedAt === null ? null : $this->storage->next($report->station, $startedAt);
            $known = $this->known($report, $startedAt, $now, $previous, $next);
            $isSameItem = $known !== null;

            if ($known === null) {
                $at = $startedAt ?? $now;
                $neighbors = $this->nearestFirst([$previous, $next], $at);
                $covering = array_find($neighbors, fn(Play $play): bool => $this->matcher->isCovering($play, $report->source, $at));

                if ($covering !== null) {
                    return new RecordedPlay($covering, isNew: false);
                }

                $known = array_find($neighbors, fn(Play $play): bool => $this->matcher->isReplaceable($play, $report->source, $at));
            }

            if ($known === null) {
                return new RecordedPlay($this->add($report, $startedAt, $now, $previous), isNew: true);
            }

            if ($this->config->sourceRankingFor($report->station)->isBetter($report->source, $known->source)) {
                $known = $this->replace($known, $report, $startedAt, $isSameItem);
            }

            return new RecordedPlay($this->extend($known, $report, $startedAt, $now, $previous, $next), isNew: false);
        });

        return $recorded->play->songId === null ? new RecordedPlay($this->link($recorded->play), $recorded->isNew) : $recorded;
    }

    /**
     * Ends what is playing, for sources that say when an item or the whole station stops.
     *
     * @param string|null $source Who says so. It is ignored when a better source started the item.
     *
     * @return Play|null Null when nothing was playing, or it goes on.
     *
     * @throws InvalidArgumentException when the station cannot be used
     * @throws StorageException
     */
    public function stop(string $station, ?DateTimeImmutable $at = null, ?string $source = null): ?Play
    {
        StationId::check($station);

        return $this->storage->lock($station, function () use ($station, $at, $source): ?Play {
            $play = $this->storage->latest($station);
            $end = UtcTime::from($at ?? $this->now());

            // A stop that comes in late is about an item before this one.
            if ($play === null || ($play->endedAt !== null && $play->endedAt <= $end) || ($at !== null && $end < $play->startedAt)) {
                return null;
            }

            if ($source !== null && $this->matcher->isCovering($play, $source, $this->now())) {
                return null;
            }

            $play = $play->endedAt === null && $this->matcher->isOver($play, $end)
                ? $this->endBefore($play, $end)
                : $play->endingAt(UtcTime::latest($play->startedAt, $end), isEstimated: false);
            $this->storage->save($play);

            return $play;
        });
    }

    /**
     * What is playing at this moment, or null when nothing is, or when it is an ad or another type you did not ask for.
     *
     * @param list<ItemType> $types
     *
     * @throws InvalidArgumentException when the station cannot be used
     * @throws StorageException
     */
    public function nowPlaying(string $station, array $types = ItemType::PUBLIC): ?Play
    {
        $play = $this->storage->latest(StationId::check($station));
        $now = $this->now();

        return $play === null
            || $play->hiddenAt !== null
            || ! in_array($play->type, $types, true)
            || ($play->endedAt === null ? $this->matcher->isOver($play, $now) : $play->endedAt <= $now) ? null : $play;
    }

    /**
     * One play by its ID, also when it is hidden or not a song.
     *
     * @return Play|null Null when it does not exist.
     *
     * @throws StorageException
     */
    public function find(string $id): ?Play
    {
        return $this->storage->find($id);
    }

    /**
     * The first play that started after a time, also when it is hidden or not a song. This skips stretches without plays.
     *
     * @throws InvalidArgumentException when the station or the time cannot be used
     * @throws StorageException
     */
    public function next(string $station, DateTimeImmutable $after): ?Play
    {
        return $this->storage->next(StationId::check($station), UtcTime::toSearch($after));
    }

    /**
     * The newest songs, including the one that is playing.
     *
     * @param int $limit From 1 to 500.
     *
     * @return list<Play>
     *
     * @throws InvalidArgumentException when the station or the limit cannot be used
     * @throws StorageException
     */
    public function recent(string $station, int $limit = 20): array
    {
        return $this->search(new PlayQuery($station, limit: $limit))->plays;
    }

    /**
     * With a song library, a text also finds plays by the names that the library has for their song, such as those
     * that were corrected there. That works for up to 500 songs with the same words, the newest first.
     *
     * @throws InvalidArgumentException when `olderThan` is not a play of this station
     * @throws StorageException
     */
    public function search(PlayQuery $query): PlayPage
    {
        if ($this->songs !== null && $query->words() !== []) {
            $query = $query->withSongIds($this->songIds($this->songs, $query->text));
        }

        return $this->storage->search($query->minimumPlayTime === null ? $query->withMinimumPlayTime($this->config->minimumPlayTime) : $query);
    }

    /**
     * The station's own clock and calendar, to show times and to search by day.
     */
    public function localTime(string $station): LocalTime
    {
        return new LocalTime($this->config->timeZoneFor($station));
    }

    /**
     * The best that is known about each play, ready to show.
     *
     * Names come from the song library once it has found the song, so a song that is corrected there is right in the
     * whole history. A play that was corrected by hand keeps its own names. Without a library, you get the play's details.
     *
     * @param list<Play> $plays
     *
     * @return list<PlayDetails> In the same order.
     *
     * @throws StorageException
     */
    public function details(array $plays): array
    {
        $songs = [];

        foreach ($plays as $play) {
            if ($play->songId !== null && ! array_key_exists($play->songId, $songs)) {
                $songs[$play->songId] = $this->song($play->songId);
            }
        }

        return array_map(static fn(Play $play): PlayDetails => new PlayDetails($play, $songs[$play->songId ?? ''] ?? null), $plays);
    }

    /**
     * Links plays that have no song yet, such as those from before you had a song library.
     *
     * @param DateTimeImmutable|null $from Only plays that started at this time or later.
     *
     * @return int How many were linked.
     *
     * @throws InvalidArgumentException when the station or the time cannot be used
     * @throws StorageException
     */
    public function linkSongs(string $station, ?DateTimeImmutable $from = null): int
    {
        $linked = 0;
        $olderThan = null;

        do {
            $page = $this->storage->search(new PlayQuery($station, from: $from, includeHidden: true, limit: self::PAGE, olderThan: $olderThan));

            foreach ($page->plays as $play) {
                if ($play->songId === null && $this->link($play)->songId !== null) {
                    $linked++;
                }
            }

            $olderThan = $page->next;
        } while ($olderThan !== null);

        return $linked;
    }

    /**
     * Corrects one play by hand. Sources can no longer change its details afterwards.
     *
     * Leave out what should stay the same. Empty text removes a value, except for the title. To correct a song
     * everywhere it was played, correct it in the song library instead.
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
        $play = $this->change($id, function (Play $play) use ($artist, $title, $album, $label, $type): Play {
            $corrected = $play->withCorrection($this->now(), $artist, $title, $album, $label, $type);
            $isSameSong = $corrected->canBeSong() && [$corrected->artist, $corrected->title] === [$play->artist, $play->title];

            return $isSameSong || $this->songs === null ? $corrected : $corrected->withSong(null);
        });

        return $play->songId === null ? $this->link($play) : $play;
    }

    /**
     * Leaves a play out of the history. It is kept, so that it can be restored and is not added again.
     *
     * @throws PlayNotFoundException
     * @throws StorageException
     */
    public function hide(string $id): Play
    {
        return $this->change($id, fn(Play $play): Play => $play->withHiddenAt($this->now()));
    }

    /**
     * @throws PlayNotFoundException
     * @throws StorageException
     */
    public function restore(string $id): Play
    {
        return $this->change($id, static fn(Play $play): Play => $play->withHiddenAt(null));
    }

    /**
     * The categories that sources have sent, most used first, to see which ones still need a rule.
     *
     * @param DateTimeImmutable|null $from Only plays that started at this time or later.
     *
     * @return list<UsedCategory>
     *
     * @throws InvalidArgumentException when the station or the time cannot be used
     * @throws StorageException
     */
    public function categories(string $station, ?DateTimeImmutable $from = null): array
    {
        StationId::check($station);
        $rules = $this->config->typeRulesFor($station);
        $used = [];

        foreach ($this->storage->countCategories($station, $from === null ? null : UtcTime::toSearch($from)) as $category => $plays) {
            $used[] = new UsedCategory((string) $category, $plays, $rules->typeOfCategory((string) $category));
        }

        return $used;
    }

    /**
     * Applies your TypeRules and title formats to plays that are already in the history. Call this after changing them.
     *
     * Plays that were corrected by hand stay as they are.
     *
     * @param DateTimeImmutable|null $from Only plays that started at this time or later.
     *
     * @return int How many plays got another type or other names.
     *
     * @throws InvalidArgumentException when the station or the time cannot be used
     * @throws StorageException
     */
    public function applyRules(string $station, ?DateTimeImmutable $from = null): int
    {
        StationId::check($station);
        [$rules, $formats] = [$this->config->typeRulesFor($station), $this->config->titleFormatsFor($station)];
        $changed = 0;
        $olderThan = null;

        do {
            // One page at a time, so that new reports do not have to wait for all of it.
            [$olderThan, $plays] = $this->storage->lock($station, function () use ($station, $from, $rules, $formats, $olderThan): array {
                $page = $this->storage->search(new PlayQuery($station, from: $from, types: ItemType::cases(), includeHidden: true, limit: self::PAGE, olderThan: $olderThan));
                $plays = [];

                foreach ($page->plays as $play) {
                    $updated = $play->namedBy($formats)->sortedBy($rules);

                    if ([$updated->type, $updated->artist, $updated->title, $updated->songId] !== [$play->type, $play->artist, $play->title, $play->songId]) {
                        $this->storage->save($updated);
                        $plays[] = $updated;
                    }
                }

                return [$page->next, $plays];
            });
            $changed += count($plays);

            foreach ($plays as $play) {
                if ($play->songId === null) {
                    $this->link($play);
                }
            }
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

    /**
     * Finds the play's song in the library, or adds it there. This never uses the network.
     *
     * It happens outside of the lock, so that the library does not hold up other reports.
     */
    private function link(Play $play): Play
    {
        if ($this->songs === null || $play->artist === null || ! $play->canBeSong()) {
            return $play;
        }

        try {
            $song = $this->songs->remember(new SongReport($play->artist, $play->title, $play->album, $play->label, $play->isrc, $play->duration));
        } catch (SongLibraryExceptionInterface $exception) {
            throw $this->libraryFailure($exception);
        }

        return $this->change($play->id, static function (Play $current) use ($play, $song): Play {
            // A person may have corrected it in the meantime.
            $isUnchanged = [$current->artist, $current->title, $current->type] === [$play->artist, $play->title, $play->type];

            return $isUnchanged ? $current->withSong($song->id) : $current;
        });
    }

    private function song(string $id): ?Song
    {
        try {
            return $this->songs?->find($id);
        } catch (SongLibraryExceptionInterface $exception) {
            throw $this->libraryFailure($exception);
        }
    }

    /**
     * @return list<string>
     */
    private function songIds(SongLibrary $songs, string $text): array
    {
        try {
            return $songs->searchIds($text);
        } catch (SongLibraryExceptionInterface $exception) {
            throw $this->libraryFailure($exception);
        }
    }

    private function libraryFailure(SongLibraryExceptionInterface $exception): StorageException
    {
        return new StorageException("The song library could not do this: {$exception->getMessage()}", previous: $exception);
    }

    private function known(PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $previous, ?Play $next): ?Play
    {
        if ($report->sourcePlayId !== null) {
            $play = $this->storage->findBySource($report->station, $report->source, $report->sourcePlayId);

            if ($play !== null && $this->matcher->isSameId($play, $report, $startedAt, $now)) {
                return $play;
            }
        }

        $tolerance = $this->config->startTolerance;
        // Several short items can start within the tolerance, so the ones right before and after are not enough.
        $around = $startedAt === null ? [] : $this->storage->between($report->station, UtcTime::add($startedAt, -$tolerance), UtcTime::add($startedAt, $tolerance));

        return array_find($this->nearestFirst([$previous, $next, ...$around], $startedAt ?? $now), fn(Play $play): bool => $this->matcher->isSame($play, $report, $startedAt, $now))
            ?? ($startedAt === null ? $this->knownFromBehind($report, $now, $previous) : null);
    }

    /**
     * @param array<Play|null> $plays
     *
     * @return list<Play>
     */
    private function nearestFirst(array $plays, DateTimeImmutable $at): array
    {
        $plays = array_values(array_filter($plays));
        usort($plays, static fn(Play $a, Play $b): int => abs(UtcTime::between($a->startedAt, $at)) <=> abs(UtcTime::between($b->startedAt, $at)));

        return $plays;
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

    private function add(PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $latest): Play
    {
        // Another source's clock may be ahead of ours, and this one still comes after it.
        $start = $this->freeStart($report->station, $startedAt ?? UtcTime::latest($now, $latest->startedAt ?? $now));
        $previous = $this->storage->latest($report->station, $start);
        $next = $this->storage->next($report->station, $start);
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
        )->namedBy($this->config->titleFormatsFor($report->station))->sortedBy($this->config->typeRulesFor($report->station));

        if (! $report->isPast && $next === null) {
            $play = $play->seenAt($now);
        }

        $this->endPrevious($previous, $start);
        $play = $this->withReportedEnd($play, $report, $next);

        if ($play->endedAt === null && $next !== null) {
            $play = $this->endBefore($play, $next->startedAt);
        }

        $this->storage->save($play);

        return $play;
    }

    /**
     * Lets a better source say what a play was. The play before it then ends when this one really started.
     */
    private function replace(Play $play, PlayReport $report, ?DateTimeImmutable $startedAt, bool $isSameItem): Play
    {
        $replaced = $play->replacedBy($report, $isSameItem)->namedBy($this->config->titleFormatsFor($play->station));

        if ($startedAt === null || ($play->endedAt !== null && $play->endedAt <= $startedAt)) {
            return $replaced;
        }

        $before = $this->storage->latest($play->station, UtcTime::add($play->startedAt, -0.001));

        if ($before !== null && $before->startedAt >= $startedAt) {
            return $replaced;
        }

        if ($before !== null && $before->endIsEstimated) {
            // It may also have gone on for longer than the backup knew.
            $this->storage->save($this->endBefore($before, $startedAt));
        } else {
            $this->endPrevious($before, $startedAt);
        }

        return $replaced->startingAt($startedAt);
    }

    private function extend(Play $play, PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now, ?Play $previous, ?Play $next): Play
    {
        $isBackup = $this->config->sourceRankingFor($play->station)->isBetter($play->source, $report->source);
        $extended = $play->withDetailsFrom($report, $isBackup)->sortedBy($this->config->typeRulesFor($play->station));

        if (! $report->isPast && $this->storage->latest($play->station)?->id === $play->id) {
            // The source stopped for a moment, and went on with the same item.
            if ($play->endedAt !== null && $play->source === $report->source && $report->endedAt === null) {
                $extended = $extended->continuing();
            }

            if ($extended->endedAt === null) {
                $extended = $extended->seenAt($now);
            }
        }

        // It was first noticed while it was already playing, and now a source says when it really started.
        if ($startedAt !== null && ! $isBackup && $play->startIsEstimated && $play->id === $next?->id) {
            $start = $this->freeStart($play->station, $startedAt);
            $extended = $extended->startingAt($start);
            $this->endPrevious($previous, $start);
        }

        if ($report->endedAt !== null && ! $isBackup) {
            $extended = $this->withReportedEnd($extended, $report, $this->storage->next($play->station, $play->startedAt));
        }

        $this->storage->save($extended);

        return $extended;
    }

    /**
     * Two items can have the same start, when one was skipped right away. A millisecond keeps them in order.
     *
     * @throws UnusableTimeException when so many started at once that it cannot be right
     */
    private function freeStart(string $station, DateTimeImmutable $start): DateTimeImmutable
    {
        $plays = $this->storage->between($station, $start, UtcTime::add($start, self::MOST_AT_ONCE / 1000));

        if (count($plays) >= self::MOST_AT_ONCE) {
            throw new UnusableTimeException('Too many items started at the same moment.');
        }

        // The oldest come first, so the first gap is free.
        foreach ($plays as $play) {
            if (UtcTime::between($play->startedAt, $start) === 0.0) {
                $start = UtcTime::add($start, 0.001);
            }
        }

        return $start;
    }

    private function withReportedEnd(Play $play, PlayReport $report, ?Play $next): Play
    {
        if ($report->endedAt === null || $report->endedAt <= $play->startedAt || ($play->endedAt !== null && ! $play->endIsEstimated)) {
            return $play;
        }

        return $next !== null && $report->endedAt > $next->startedAt
            ? $play->endingAt($next->startedAt, isEstimated: true)
            : $play->endingAt($report->endedAt, isEstimated: false);
    }

    /**
     * Makes sure that a play is over when another one starts, also when its source said that it would take longer.
     */
    private function endPrevious(?Play $previous, DateTimeImmutable $nextStart): void
    {
        if ($previous === null || ($previous->endedAt !== null && $previous->endedAt <= $nextStart)) {
            return;
        }

        $isExact = $previous->endedAt !== null && ! $previous->endIsEstimated;
        $this->storage->save($isExact ? $previous->endingAt($nextStart, isEstimated: true) : $this->endBefore($previous, $nextStart));
    }

    /**
     * Ends a play when the next one starts, or when it was probably over if nothing was heard for a while in between.
     */
    private function endBefore(Play $play, DateTimeImmutable $nextStart): Play
    {
        if (! $this->matcher->hasSignOfEnd($play)) {
            // It is shown as playing for this long too.
            $longestEnd = UtcTime::add($play->lastSeenAt, $this->config->quietAfter);

            return $play->endingAt($nextStart < $longestEnd ? $nextStart : $longestEnd, isEstimated: true);
        }

        $end = $this->matcher->probableEnd($play);
        // Without a length, a source that is asked now and then leaves gaps of its own.
        $longestGap = $play->duration === null ? $this->config->quietAfter : $this->config->startTolerance;
        $hasGap = UtcTime::between($end, $nextStart) > $longestGap;

        return $play->endingAt($hasGap ? $end : $nextStart, isEstimated: true);
    }

    /**
     * @param Closure(Play): Play $change
     */
    private function change(string $id, Closure $change): Play
    {
        $station = $this->storage->find($id)->station ?? throw new PlayNotFoundException('There is no play with this ID.');

        return $this->storage->lock($station, function () use ($id, $change): Play {
            // A source may have changed it while we waited.
            $play = $this->storage->find($id) ?? throw new PlayNotFoundException('There is no play with this ID.');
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
