<?php

declare(strict_types=1);

namespace AmpedRadio\PlaylistHistory\Tests\Unit\Example;

use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs a copy of examples/website, as someone who follows docs/website.md does, with a source that needs no network.
 */
final class WebsiteTest extends TestCase
{
    private const string EXAMPLE = __DIR__ . '/../../../examples/website';

    private const array FILES = ['Station.php', 'install.php', 'collect.php', 'look-up.php', 'public/index.php', 'public/now-playing.php'];

    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/playlist-history-' . bin2hex(random_bytes(8));
        mkdir("{$this->folder}/public", recursive: true);
        mkdir("{$this->folder}/vendor");

        foreach (self::FILES as $file) {
            copy(self::EXAMPLE . "/{$file}", "{$this->folder}/{$file}");
        }

        $autoload = var_export(realpath(__DIR__ . '/../../../vendor/autoload.php'), true);
        $source = var_export(realpath(__DIR__ . '/../../ExampleSource.php'), true);
        file_put_contents("{$this->folder}/vendor/autoload.php", "<?php require_once {$autoload}; require_once {$source};");

        $settings = str_replace(
            "new LautFmSource('eins')",
            'new AmpedRadio\PlaylistHistory\Tests\ExampleSource()',
            (string) file_get_contents("{$this->folder}/Station.php"),
            $replaced,
        );
        self::assertSame(1, $replaced);
        file_put_contents("{$this->folder}/Station.php", $settings);

        self::assertSame("The database is ready.\n", $this->runFile('install.php'));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (['public', 'vendor', 'data', ''] as $folder) {
            $files = glob("{$this->folder}/{$folder}/*");
            array_map(unlink(...), array_filter($files === false ? [] : $files, is_file(...)));
            rmdir("{$this->folder}/{$folder}");
        }
    }

    #[Test]
    public function it_shows_what_was_collected(): void
    {
        self::assertSame("New: Tom & <b>Jerry</b> - Smooth\nNew: Dido - Thank You\n", $this->runFile('collect.php', '--once'));
        self::assertSame('', $this->runFile('collect.php', '--once'));

        self::assertSame(
            ['artist' => 'Tom & <b>Jerry</b>', 'title' => 'Smooth', 'album' => 'Supernatural', 'artwork' => null, 'links' => []],
            json_decode($this->runFile('public/now-playing.php'), true),
        );

        $page = $this->runFile('public/index.php');
        self::assertStringContainsString('<td>Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;</td>', $page);
        self::assertStringNotContainsString('<b>', $page);
    }

    #[Test]
    public function it_works_before_anything_was_collected(): void
    {
        self::assertSame('null', $this->runFile('public/now-playing.php'));
        self::assertStringContainsString('No songs were saved on this day.', $this->runFile('public/index.php'));
        self::assertSame('', $this->runFile('look-up.php'));
    }

    #[Test]
    public function it_refuses_a_day_that_does_not_exist(): void
    {
        self::assertSame('There is no such day.', $this->runFile('public/index.php', query: ['date' => '2026-02-31']));
        self::assertSame('There is no such day.', $this->runFile('public/index.php', query: ['date' => ['2026-02-01']]));
    }

    /**
     * @param array<string, mixed> $query
     */
    private function runFile(string $file, string $argument = '', array $query = []): string
    {
        $code = '$_GET = ' . var_export($query, true) . '; require ' . var_export("{$this->folder}/{$file}", true) . ';';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, '--', $argument], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        self::assertSame('', stream_get_contents($pipes[2]));
        self::assertSame(0, proc_close($process));

        return $output;
    }
}
