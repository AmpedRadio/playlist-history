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
     */
    public function isRecent(Play $play, ?DateTimeImmutable $startedAt, DateTimeImmutable $now): bool
    {
        return abs(UtcTime::between($play->startedAt, $startedAt ?? $now)) <= self::SAME_ID_WITHIN;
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
     * Whether nothing was heard about a play for so long that it is probably over.
     */
    public function isQuiet(Play $play, DateTimeImmutable $now): bool
    {
        $lastSign = UtcTime::latest($play->lastSeenAt, $play->expectedEnd() ?? $play->lastSeenAt);

        return UtcTime::between($lastSign, $now) > $this->config->quietAfter;
    }

    /**
     * Whether a source keeps naming an item that must have ended long ago. Some do that when they stop working.
     */
    public function isStuck(Play $play, DateTimeImmutable $now): bool
    {
        return UtcTime::between($play->startedAt, $now) > ($play->duration ?? self::LONGEST_PLAY) + $this->config->quietAfter;
    }

    /**
     * Compares what was sent, because the play's own names may have been corrected since.
     */
    private function hasSameNames(Play $play, PlayReport $report): bool
    {
        return PlainText::from("{$play->originalArtist} {$play->originalTitle}") === PlainText::from("{$report->originalArtist} {$report->originalTitle}");
    }
}
