<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Play;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use DateTimeImmutable;

/**
 * Decides whether a report is about a play that is already in the history.
 *
 * Sources repeat themselves: they are asked every few seconds, send a message again after a lost connection, or
 * run next to another source for the same station. A song can also really be played twice in a row.
 *
 * @internal
 */
final readonly class PlayMatcher
{
    /** A source's play IDs can start over some day. */
    private const float SAME_ID_WITHIN = 86_400.0;

    /** Nothing plays for more than a day, unless its length says so. */
    private const float LONGEST_PLAY = 86_400.0;

    public function __construct(
        private HistoryConfig $config,
    ) {}

    /**
     * Whether a play with the same ID from the same source is not just an old one whose ID was used again.
     *
     * The names may differ, because a source can correct them while the item plays.
     */
    public function isSameId(Play $play, PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now): bool
    {
        $difference = abs(UtcTime::between($play->startedAt, $startedAt ?? $now));

        if ($difference > self::SAME_ID_WITHIN) {
            return false;
        }

        return $this->hasSameNames($play, $report)
            || ($startedAt === null ? ! $this->isQuiet($play, $now) : $difference <= $this->config->startTolerance);
    }

    /**
     * @param Play $play The play just before or after the reported time.
     * @param DateTimeImmutable|null $startedAt When the source says it started.
     */
    public function isSame(Play $play, PlayReport $report, ?DateTimeImmutable $startedAt, DateTimeImmutable $now): bool
    {
        $hasOtherId = $play->source === $report->source
            && $play->sourcePlayId !== null
            && $report->sourcePlayId !== null
            && $play->sourcePlayId !== $report->sourcePlayId;

        if ($hasOtherId || ! $this->hasSameNames($play, $report)) {
            return false;
        }

        if ($startedAt === null) {
            return ! $this->isQuiet($play, $now);
        }

        $difference = UtcTime::between($play->startedAt, $startedAt);

        // It may have been playing for a while before it was first noticed.
        $earliest = $play->startIsEstimated
            ? -max($this->config->quietAfter, $play->duration ?? $report->duration ?? 0.0)
            : -$this->config->startTolerance;

        return $difference >= $earliest && $difference <= $this->config->startTolerance;
    }

    /**
     * Whether a source that is not as good has to wait, because this play is from a better one that still works.
     *
     * @param DateTimeImmutable $at When the other source says that something else is playing.
     */
    public function isCovering(Play $play, string $source, DateTimeImmutable $at): bool
    {
        if (! $this->config->sourceRankingFor($play->station)->isBetter($play->source, $source)) {
            return false;
        }

        $end = $play->endedAt ?? $this->probableEnd($play);
        $isEndKnown = $play->endedAt !== null || $this->hasSignOfEnd($play);

        return UtcTime::between($at, $play->startedAt) <= $this->config->startTolerance
            && UtcTime::between($end, $at) <= ($isEndKnown ? $this->config->backupAfter : $this->config->quietAfter);
    }

    /**
     * Whether a report from a better source is about this play, although it has other names for it.
     */
    public function isReplaceable(Play $play, string $source, DateTimeImmutable $at): bool
    {
        return $this->config->sourceRankingFor($play->station)->isBetter($source, $play->source)
            && abs(UtcTime::between($play->startedAt, $at)) <= $this->config->startTolerance;
    }

    /**
     * Whether there is something to tell the end by. Some sources only say when an item starts, and not how long it is.
     */
    public function hasSignOfEnd(Play $play): bool
    {
        return $play->duration !== null || UtcTime::between($play->startedAt, $play->lastSeenAt) > $this->config->startTolerance;
    }

    /**
     * When a play ended, or will at the earliest, as far as its length and what was heard about it can tell.
     */
    public function probableEnd(Play $play): DateTimeImmutable
    {
        $expected = $play->expectedEnd();

        return $this->isStuck($play)
            ? $expected ?? UtcTime::add($play->startedAt, self::LONGEST_PLAY)
            : UtcTime::latest($play->lastSeenAt, $expected ?? $play->lastSeenAt);
    }

    /**
     * Whether a play is over by the given time, although nobody said so.
     */
    public function isOver(Play $play, DateTimeImmutable $at): bool
    {
        return UtcTime::between($this->probableEnd($play), $at) > $this->config->quietAfter;
    }

    /**
     * Whether nothing was heard about a play for so long that the same names are now another play.
     */
    public function isQuiet(Play $play, DateTimeImmutable $now): bool
    {
        $lastSign = UtcTime::latest($play->lastSeenAt, $play->expectedEnd() ?? $play->lastSeenAt);

        return UtcTime::between($lastSign, $now) > $this->config->quietAfter;
    }

    /**
     * Whether a source keeps naming an item that must have ended long ago. Some do that when they stop working.
     */
    private function isStuck(Play $play): bool
    {
        return UtcTime::between($play->startedAt, $play->lastSeenAt) > ($play->duration ?? self::LONGEST_PLAY) + $this->config->quietAfter;
    }

    /**
     * Compares what was sent, because the play's own names may have been corrected since.
     */
    private function hasSameNames(Play $play, PlayReport $report): bool
    {
        return PlainText::from("{$play->originalArtist} {$play->originalTitle}") === PlainText::from("{$report->originalArtist} {$report->originalTitle}");
    }
}
