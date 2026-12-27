<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Storage;

use AmpedRadio\PlaylistHistory\Storage\MemoryPlayStorage;
use AmpedRadio\PlaylistHistory\Storage\PlayStorageInterface;
use AmpedRadio\PlaylistHistory\Testing\PlayStorageTestCase;
use Override;

final class MemoryPlayStorageTest extends PlayStorageTestCase
{
    #[Override]
    protected function createStorage(): PlayStorageInterface
    {
        return new MemoryPlayStorage();
    }
}
