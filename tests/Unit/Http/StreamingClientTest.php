<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Http;

use AmpedRadio\PlaylistHistory\Exception\ConnectionException;
use AmpedRadio\PlaylistHistory\Exception\SourceUnavailableException;
use AmpedRadio\PlaylistHistory\Http\HlsFetcher;
use AmpedRadio\PlaylistHistory\Http\MessageFetcher;
use AmpedRadio\PlaylistHistory\Http\StreamInfoFetcher;
use AmpedRadio\PlaylistHistory\Http\StreamingClient;
use AmpedRadio\PlaylistHistory\Source\StreamSource;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use GuzzleHttp\Psr7\Request;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Uses a real server on this computer, because this is about what goes over the line.
 */
final class StreamingClientTest extends TestCase
{
    /** @var resource */
    private mixed $process;

    /** @var resource */
    private mixed $output;

    private string $server;

    #[Override]
    protected function setUp(): void
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/../../server.php'], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $this->process = $process;
        $this->output = $pipes[1];
        $this->server = '127.0.0.1:' . trim((string) fgets($this->output));
    }

    #[Override]
    protected function tearDown(): void
    {
        proc_terminate($this->process);
        fclose($this->output);
        proc_close($this->process);
    }

    #[Test]
    public function it_gives_the_answer_while_it_is_coming_in_and_hangs_up(): void
    {
        $body = $this->get('/endless-body')->getBody();

        self::assertSame(str_repeat('a', 25), $body->read(25));
        $body->close();
        self::assertSame("hung up\n", fgets($this->output));
    }

    #[Test]
    #[TestWith(['/slow-headers'], 'while the headers come in')]
    #[TestWith(['/slow-body'], 'while the body comes in')]
    public function it_stops_when_the_time_is_up(string $path): void
    {
        $start = microtime(true);

        try {
            $this->get($path, 0.5)->getBody()->getContents();
            self::fail('It did not stop.');
        } catch (ConnectionException $exception) {
            self::assertStringContainsString('timed out', $exception->getMessage());
            self::assertEqualsWithDelta(0.5, microtime(true) - $start, 0.4);
        }
    }

    #[Test]
    #[TestWith(['/endless-headers'], 'headers without end')]
    #[TestWith(['/nonsense'], 'not HTTP')]
    #[TestWith(['/600'], 'a status that does not exist')]
    #[TestWith(['/cut'], 'stops too early')]
    public function it_refuses_an_answer_that_is_wrong(string $path): void
    {
        $this->expectException(ConnectionException::class);

        $this->get($path)->getBody()->getContents();
    }

    #[Test]
    public function it_does_not_collect_what_comes_before_the_real_answer(): void
    {
        memory_reset_peak_usage();
        $before = memory_get_usage();

        try {
            $this->get('/switch', 2.0);
            self::fail('It was accepted.');
        } catch (ConnectionException) {
            self::assertLessThan(2_000_000, memory_get_peak_usage() - $before);
        }
    }

    #[Test]
    public function it_does_not_start_the_time_again_after_a_redirect(): void
    {
        $start = microtime(true);

        try {
            new StreamInfoFetcher(maxTime: 0.7)->fetch("http://{$this->server}/slow-redirect", new UrlPolicy([$this->server]));
            self::fail('It was not stopped.');
        } catch (SourceUnavailableException) {
            self::assertEqualsWithDelta(0.7, microtime(true) - $start, 0.2);
        }
    }

    #[Test]
    public function it_keeps_a_secret_in_the_address_out_of_stack_traces(): void
    {
        $setting = ini_set('zend.exception_ignore_args', '0');

        try {
            new StreamSource("http://{$this->server}/nonsense?key=SECRET")->latest('wxyz');
            self::fail('It was accepted.');
        } catch (SourceUnavailableException $exception) {
            for ($error = $exception; $error !== null; $error = $error->getPrevious()) {
                $arguments = array_merge(...array_map(static fn(array $call): array => $call['args'] ?? [], $error->getTrace()));
                self::assertStringNotContainsString('SECRET', $error->getMessage() . print_r(array_filter($arguments, is_string(...)), true));
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $setting);
        }
    }

    #[Test]
    public function it_reads_the_status_and_headers_of_the_real_answer(): void
    {
        $response = $this->get('/early-hints');

        self::assertSame([200, 'a, b', '', 'done'], [$response->getStatusCode(), $response->getHeaderLine('X-Two'), $response->getHeaderLine('Link'), (string) $response->getBody()]);
    }

    #[Test]
    public function it_does_not_follow_a_redirect(): void
    {
        $response = $this->get('/redirect');

        self::assertSame([302, '/cut', ''], [$response->getStatusCode(), $response->getHeaderLine('Location'), (string) $response->getBody()]);
    }

    #[Test]
    public function it_sends_the_headers(): void
    {
        self::assertStringContainsString("User-Agent: my-app\r\n", (string) $this->get('/headers')->getBody());
    }

    #[Test]
    public function it_reports_a_server_that_cannot_be_reached(): void
    {
        $this->expectException(ConnectionException::class);

        new StreamingClient(1.0)->sendRequest(new Request('GET', 'http://127.0.0.1:1/'));
    }

    #[Test]
    #[TestWith(['/zip', 'sent a compressed answer, although it was asked not to.'])]
    #[TestWith(['/endless-body', 'sent more than 1000000 bytes.'])]
    public function it_protects_the_messages_of_services(string $path, string $message): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs("127.0.0.1 {$message}");

        new MessageFetcher()->fetch("http://{$this->server}{$path}");
    }

    #[Test]
    public function it_waits_for_a_quiet_stream_until_the_time_is_up(): void
    {
        self::assertSame('', new StreamInfoFetcher(maxTime: 0.5)->fetch("http://{$this->server}/quiet-stream", new UrlPolicy([$this->server])));
    }

    #[Test]
    public function it_says_that_a_file_took_too_long(): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIs('127.0.0.1 took too long.');

        new HlsFetcher(maxTime: 0.5)->fetch("http://{$this->server}/quiet-stream", new UrlPolicy([$this->server]));
    }

    #[Test]
    public function it_protects_streams(): void
    {
        $this->expectException(SourceUnavailableException::class);

        new HlsFetcher(maxTime: 0.5)->fetch("http://{$this->server}/slow-headers", new UrlPolicy([$this->server]));
    }

    private function get(string $path, float $maxTime = 5.0): ResponseInterface
    {
        return new StreamingClient($maxTime)->sendRequest(new Request('GET', "http://{$this->server}{$path}", ['User-Agent' => 'my-app']));
    }
}
