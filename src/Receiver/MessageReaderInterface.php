<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Receiver;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Exception\UnreadableMessageException;

/**
 * Understands the messages of one service, however they arrive.
 *
 * Implement this to support another service that sends messages to you. A reader only says what a message means.
 * PlayReceiver puts it in the history.
 */
interface MessageReaderInterface
{
    /**
     * @param string $station Your own ID for the station that the message is about.
     *
     * @throws UnreadableMessageException
     * @throws InvalidArgumentException when the station ID cannot be used
     */
    public function read(string $station, string $message): StationUpdate;
}
