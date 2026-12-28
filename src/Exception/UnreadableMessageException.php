<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use RuntimeException;

/**
 * Thrown when a message is not in the format that its reader knows.
 */
final class UnreadableMessageException extends RuntimeException implements PlaylistHistoryExceptionInterface {}
