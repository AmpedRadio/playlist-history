<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Config;

use AmpedRadio\PlaylistHistory\Config\HistoryConfig;
use AmpedRadio\PlaylistHistory\Storage\PlayQuery;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HistoryConfigTest extends TestCase
{
    #[Test]
    public function it_has_the_defaults_that_the_readme_names(): void
    {
        $config = new HistoryConfig();

        self::assertSame([900.0, 60.0, 30, 120.0, 0.0, 'UTC'], [
            $config->quietAfter,
            $config->startTolerance,
            $config->payloadDays,
            $config->backupAfter,
            $config->minimumPlayTime,
            $config->timeZone->getName(),
        ]);
        self::assertSame(50, new PlayQuery('wxyz')->limit);
    }
}
