<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Http;

use AmpedRadio\PlaylistHistory\Exception\InvalidArgumentException;
use CurlHandle;
use CurlMultiHandle;
use Psr\Http\Message\RequestInterface;
use SensitiveParameter;

/**
 * One answer that is coming in. It only moves on when somebody waits for more.
 *
 * @internal
 */
final class Transfer
{
    private const int MOST_HEADER_BYTES = 65_536;

    private readonly CurlMultiHandle $transfers;

    private readonly CurlHandle $curl;

    private int $status = 0;

    /** @var array<string, list<string>> */
    private array $headers = [];

    private int $headerBytes = 0;

    private bool $hasHeaders = false;

    private string $bytes = '';

    private bool $isDone = false;

    private bool $isHungUp = false;

    private ?string $error = null;

    /** Why we stopped it ourselves. */
    private ?string $refusal = null;

    public function __construct(#[SensitiveParameter] RequestInterface $request, float $maxTime)
    {
        $url = (string) $request->getUri();
        $lines = [];

        if ($url === '') {
            throw new InvalidArgumentException('The address is empty.');
        }

        foreach ($request->getHeaders() as $name => $values) {
            $lines[] = "{$name}: " . implode(', ', $values);
        }

        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => max(1, (int) ceil($maxTime * 1000)),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => $this->addHeader(...),
            CURLOPT_WRITEFUNCTION => $this->addBytes(...),
        ]);
        $this->transfers = curl_multi_init();
        curl_multi_add_handle($this->transfers, $this->curl);
    }

    /**
     * @return bool False when it failed before all headers were in.
     */
    public function waitForHeaders(): bool
    {
        while (! $this->hasHeaders && ! $this->isDone) {
            $this->continue();
        }

        return $this->hasHeaders;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @return string What came in since the last time. Empty at the end, or when it failed.
     */
    public function read(): string
    {
        while ($this->bytes === '' && ! $this->isDone) {
            $this->continue();
        }

        $bytes = $this->bytes;
        $this->bytes = '';

        return $bytes;
    }

    public function hangUp(): void
    {
        if (! $this->isHungUp) {
            curl_multi_remove_handle($this->transfers, $this->curl);
            $this->isHungUp = true;
            $this->isDone = true;
            $this->bytes = '';
        }
    }

    /**
     * Why it stopped too early, or null when it did not.
     */
    public function error(): ?string
    {
        return $this->error;
    }

    private function continue(): void
    {
        $code = curl_multi_exec($this->transfers, $running);

        if ($code !== CURLM_OK) {
            $this->isDone = true;
            $this->error = curl_multi_strerror($code) ?? 'The transfer failed.';

            return;
        }

        if ($running > 0) {
            // Nothing to do until more comes in, or the time is up.
            if ($this->bytes === '') {
                curl_multi_select($this->transfers, 0.25);
            }

            return;
        }

        $this->isDone = true;
        $result = curl_multi_info_read($this->transfers)['result'] ?? null;

        if ($result !== CURLE_OK) {
            $message = $this->refusal ?? curl_error($this->curl);
            $this->error = $message === '' ? 'The connection failed.' : $message;
        }
    }

    /**
     * @return int Anything but the length makes cURL stop.
     */
    private function addHeader(CurlHandle $curl, string $line): int
    {
        $this->headerBytes += strlen($line);

        if ($this->headerBytes > self::MOST_HEADER_BYTES) {
            $this->refusal = 'The headers are too long.';

            return 0;
        }

        if (preg_match('/^HTTP\/\S+ (\d{3})/', $line, $match) === 1) {
            $this->status = (int) $match[1];
            $this->headers = [];

            if ($this->status > 599) {
                $this->refusal = 'The answer has a status that does not exist.';

                return 0;
            }
        } elseif (trim($line) === '') {
            // Something like "103 Early Hints" comes before the real answer.
            $this->hasHeaders = $this->status >= 200;
        } elseif (preg_match('/^([!#$%&\'*+.^_`|~0-9A-Za-z-]+):[ \t]*([^\x00-\x08\x0A-\x1F\x7F]*?)[ \t]*\r?\n?$/D', $line, $match) === 1) {
            $this->headers[strtolower($match[1])][] = $match[2];
        }

        return strlen($line);
    }

    private function addBytes(CurlHandle $curl, string $bytes): int
    {
        // Such as after "101 Switching Protocols", which was not asked for.
        if (! $this->hasHeaders) {
            $this->refusal = 'The answer is not complete.';

            return 0;
        }

        $this->bytes .= $bytes;

        return strlen($bytes);
    }
}
