<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Config;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use DateTimeZone;

/**
 * All settings in one place. Every setting has a default, so pass only the ones you want to change, by name.
 */
final readonly class HistoryConfig
{
    /** @var array<list<TitleFormat>> By station ID. */
    private array $titleFormats;

    private SourceRanking $sourceRanking;

    /** @var array<SourceRanking> By station ID. */
    private array $stationSourceRankings;

    /**
     * @param float $quietAfter Seconds without news after which an item no longer counts as playing. The same item is then a new play. When its length is known, this counts from its end.
     * @param float $startTolerance How many seconds one source may run behind another. Start times of one play may differ this much too.
     * @param int $payloadDays How many days to keep the original messages. The original artist and title are always kept.
     * @param TypeRules $typeRules How to tell songs from ads, jingles and the like.
     * @param array<string, TypeRules> $stationTypeRules Other rules for some stations, by station ID. These replace `typeRules` for that station.
     * @param array<list<string>> $stationTitleFormats How a station writes its titles, by station ID, when that is not "Artist - Title". For example `['wxyz' => ['Deep Disco - {artist} - {title}']]`. See TitleFormat. The first one that fits is used.
     * @param list<string> $sourceRanking The names of your sources, the best first, such as `['rivendell', 'stream']`. A source only fills in details while a better one works, and takes over when that goes silent. Without this, all sources count the same.
     * @param array<list<string>> $stationSourceRankings Another ranking for some stations, by station ID.
     * @param float $backupAfter How many seconds after an item of a better source should have ended the next source may take over. When its end cannot be known, that is `quietAfter` after it was last named.
     * @param DateTimeZone $timeZone Where your stations are, for `PlaylistHistory::localTime()`. Plays are saved in UTC, so you can change this at any time.
     * @param array<DateTimeZone> $stationTimeZones Another time zone for some stations, by station ID.
     * @param float $minimumPlayTime Songs and unknown items that were over sooner, in seconds, are saved but not listed or exported. 0 shows them all.
     *
     * @throws InvalidArgumentException when a setting makes no sense
     */
    public function __construct(
        public float $quietAfter = 900.0,
        public float $startTolerance = 60.0,
        public int $payloadDays = 30,
        public TypeRules $typeRules = new TypeRules(),
        public array $stationTypeRules = [],
        public array $stationTitleFormats = [],
        array $sourceRanking = [],
        array $stationSourceRankings = [],
        public float $backupAfter = 120.0,
        public DateTimeZone $timeZone = new DateTimeZone('UTC'),
        public array $stationTimeZones = [],
        public float $minimumPlayTime = 0.0,
    ) {
        $problem = match (true) {
            ! is_finite($quietAfter) || $quietAfter <= 0.0 => 'quietAfter must be more than 0 seconds',
            ! is_finite($startTolerance) || $startTolerance < 0.0 => 'startTolerance may not be negative',
            $payloadDays < 0 => 'payloadDays may not be negative',
            ! is_finite($backupAfter) || $backupAfter < 0.0 => 'backupAfter may not be negative',
            ! is_finite($minimumPlayTime) || $minimumPlayTime < 0.0 => 'minimumPlayTime may not be negative',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidArgumentException("{$problem}.");
        }

        $this->titleFormats = array_map(
            static fn(array $formats): array => array_map(static fn(string $format): TitleFormat => new TitleFormat($format), $formats),
            $stationTitleFormats,
        );
        $this->sourceRanking = new SourceRanking($sourceRanking);
        $this->stationSourceRankings = array_map(static fn(array $sources): SourceRanking => new SourceRanking($sources), $stationSourceRankings);
    }

    public function typeRulesFor(string $station): TypeRules
    {
        return $this->stationTypeRules[$station] ?? $this->typeRules;
    }

    public function timeZoneFor(string $station): DateTimeZone
    {
        return $this->stationTimeZones[$station] ?? $this->timeZone;
    }

    public function sourceRankingFor(string $station): SourceRanking
    {
        return $this->stationSourceRankings[$station] ?? $this->sourceRanking;
    }

    /**
     * @return list<TitleFormat>
     */
    public function titleFormatsFor(string $station): array
    {
        return $this->titleFormats[$station] ?? [];
    }
}
