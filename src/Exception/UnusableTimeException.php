<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use RuntimeException;

/**
 * Thrown for a past item without a start time, or with one in the future. It has no place in the history.
 */
final class UnusableTimeException extends RuntimeException implements PlaylistHistoryExceptionInterface {}
