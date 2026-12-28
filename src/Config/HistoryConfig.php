<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Config;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;

/**
 * All settings in one place. Every setting has a default, so pass only the ones you want to change, by name.
 */
final readonly class HistoryConfig
{
    /** @var array<list<TitleFormat>> By station ID. */
    private array $titleFormats;

    /**
     * @param float $quietAfter Seconds without news after which an item no longer counts as playing. The same item is then a new play. When its length is known, this counts from its end.
     * @param float $startTolerance How many seconds one source may run behind another. Start times of one play may differ this much too.
     * @param int $payloadDays How many days to keep the original messages. The original artist and title are always kept.
     * @param TypeRules $typeRules How to tell songs from ads, jingles and the like.
     * @param array<string, TypeRules> $stationTypeRules Other rules for some stations, by station ID. These replace `typeRules` for that station.
     * @param array<list<string>> $stationTitleFormats How a station writes its titles, by station ID, when that is not "Artist - Title". For example `['wxyz' => ['Deep Disco - {artist} - {title}']]`. See TitleFormat. The first one that fits is used.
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
    ) {
        $problem = match (true) {
            ! is_finite($quietAfter) || $quietAfter <= 0.0 => 'quietAfter must be more than 0 seconds',
            ! is_finite($startTolerance) || $startTolerance < 0.0 => 'startTolerance may not be negative',
            $payloadDays < 0 => 'payloadDays may not be negative',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidArgumentException("{$problem}.");
        }

        $this->titleFormats = array_map(
            static fn(array $formats): array => array_map(static fn(string $format): TitleFormat => new TitleFormat($format), $formats),
            $stationTitleFormats,
        );
    }

    public function typeRulesFor(string $station): TypeRules
    {
        return $this->stationTypeRules[$station] ?? $this->typeRules;
    }

    /**
     * @return list<TitleFormat>
     */
    public function titleFormatsFor(string $station): array
    {
        return $this->titleFormats[$station] ?? [];
    }
}
