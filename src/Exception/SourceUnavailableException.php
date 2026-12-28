<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Exception;

use RuntimeException;

/**
 * Thrown when a service could not be reached, or gave no useful answer. Trying again later may help.
 */
final class SourceUnavailableException extends RuntimeException implements PlaylistHistoryExceptionInterface {}
