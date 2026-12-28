<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Http\ServerAddress;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ServerAddressTest extends TestCase
{
    #[Test]
    #[TestWith(['https://radio.example.com/', 'https://radio.example.com'])]
    #[TestWith(['http://10.0.0.5:8000/radio/', 'http://10.0.0.5:8000/radio'])]
    #[TestWith(['http://[::1]:8000', 'http://[::1]:8000'])]
    public function it_accepts_the_address_of_a_server(string $server, string $expected): void
    {
        self::assertSame($expected, ServerAddress::from($server));
    }

    #[Test]
    #[TestWith(['radio.example.com'])]
    #[TestWith(['ftp://radio.example.com'])]
    #[TestWith(['https://user:secret@radio.example.com'])]
    #[TestWith(['https://radio.example.com:99999'])]
    #[TestWith(['https://radio.example.com:0'])]
    #[TestWith(['https://[::1'])]
    #[TestWith(['https://:80'])]
    #[TestWith(['https://radio.example.com/a%zz'])]
    public function it_refuses_one_that_can_not_be_opened(string $server): void
    {
        $this->expectException(InvalidArgumentException::class);

        ServerAddress::from($server);
    }

    #[Test]
    public function it_refuses_to_ask_an_address_that_is_not_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MessageFetcher()->fetch('https://radio.example.com:99999');
    }
}
