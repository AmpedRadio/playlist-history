<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use RuntimeException;

/**
 * Thrown when there is no play with the given ID.
 */
final class PlayNotFoundException extends RuntimeException implements PlaylistHistoryExceptionInterface {}
