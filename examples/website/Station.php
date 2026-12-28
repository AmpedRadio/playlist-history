<?php

declare(strict_types=1);

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\PlaylistHistory;
use AmpedRadio\PlaylistHistory\Receiver\SourceInterface;
use AmpedRadio\PlaylistHistory\Source\LautFmSource;
use AmpedRadio\PlaylistHistory\Storage\SqlPlayStorage;
use AmpedRadio\SongLibrary\Lookup\TrackMetadataFinder;
use AmpedRadio\SongLibrary\SongLibrary;
use AmpedRadio\SongLibrary\Storage\SqlSongStorage;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\TrackProfiler;

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Everything to change for your own station is in this file.
 */
final readonly class Station
{
    /** Your own short name for the station. Do not change it later, because the history is saved under it. */
    public const string ID = 'my-station';

    public const string NAME = 'My Station';

    public const string TIME_ZONE = 'Europe/Berlin';

    /** The name of your website and a way to reach you, for the services that look songs up. */
    public const string USER_AGENT = 'MyStationWebsite/1.0 (web@example.com)';

    /** Where the database is. Keep it outside the public folder. */
    public const string DATA = __DIR__ . '/data';

    public PDO $pdo;

    public SongLibrary $songs;

    public PlaylistHistory $history;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite:' . self::DATA . '/station.sqlite');
        $this->songs = new SongLibrary(
            new SqlSongStorage($this->pdo),
            new TrackMetadataFinder(new TrackProfiler(new ProfilerConfig(userAgent: self::USER_AGENT))),
        );
        $this->history = new PlaylistHistory(
            new SqlPlayStorage($this->pdo),
            new HistoryConfig(timeZone: new DateTimeZone(self::TIME_ZONE)),
            songs: $this->songs,
        );
    }

    /**
     * Who to ask what is playing. The docs have a page for each source.
     */
    public static function source(): SourceInterface
    {
        return new LautFmSource('eins');
    }
}
