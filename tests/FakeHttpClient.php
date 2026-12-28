<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests;

use GuzzleHttp\Psr7\Response;
use Override;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Answers with prepared responses, so that tests never use the network.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<string|ResponseInterface|Throwable> */
    private array $answers;

    /**
     * @param string|ResponseInterface|Throwable ...$answers In order.
     */
    public function __construct(string|ResponseInterface|Throwable ...$answers)
    {
        $this->answers = array_values($answers);
    }

    #[Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $answer = array_shift($this->answers) ?? throw new RuntimeException("Unexpected request: {$request->getUri()}");

        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return is_string($answer) ? new Response(200, [], $answer) : $answer;
    }

    /**
     * @return list<string>
     */
    public function urls(): array
    {
        return array_map(static fn(RequestInterface $request): string => (string) $request->getUri(), $this->requests);
    }
}
