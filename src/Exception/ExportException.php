<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use RuntimeException;

/**
 * Thrown when a file could not be written, such as when the disk is full.
 */
final class ExportException extends RuntimeException implements PlaylistHistoryExceptionInterface {}
