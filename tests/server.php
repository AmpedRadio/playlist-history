<?php

declare(strict_types=1);

/**
 * A web server that misbehaves. It answers one request after another, and says when a player hung up.
 */
$server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === false) {
    exit(1);
}

echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1), "\n";

while (is_resource($player = stream_socket_accept($server, 20))) {
    $request = '';

    while (! str_contains($request, "\r\n\r\n") && is_string($bytes = fread($player, 8_192)) && $bytes !== '') {
        $request .= $bytes;
    }

    $ok = "HTTP/1.1 200 OK\r\n";
    [$start, $more, $pause] = match (explode(' ', $request)[1] ?? '') {
        '/slow-headers' => [$ok, "X-A: b\r\n", 100_000],
        '/endless-headers' => [$ok, 'X-A: ' . str_repeat('b', 1_000) . "\r\n", 0],
        '/slow-body' => ["{$ok}\r\n", 'a', 100_000],
        '/endless-body' => ["{$ok}\r\n", str_repeat('a', 10_000), 1_000],
        '/quiet-stream' => ["{$ok}icy-metaint: 5\r\n\r\nsound\0sou", "", 0],
        // It never sends real headers after this.
        '/switch' => ["HTTP/1.1 101 Switching Protocols\r\n\r\n", str_repeat('a', 100_000), 0],
        '/600' => ["HTTP/1.1 600 Odd\r\nContent-Length: 0\r\n\r\n", '', 0],
        '/slow-redirect' => ["HTTP/1.1 302 Found\r\nLocation: /slow-redirect\r\nContent-Length: 0\r\n\r\n", '', 0],
        '/cut' => ["{$ok}Content-Length: 100\r\n\r\nabc", '', 0],
        '/early-hints' => ["HTTP/1.1 103 Early Hints\r\nLink: </a>\r\n\r\n{$ok}X-Two: a\r\nx-two: b\r\nContent-Length: 4\r\n\r\ndone", '', 0],
        '/redirect' => ["HTTP/1.1 302 Found\r\nLocation: /cut\r\nContent-Length: 0\r\n\r\n", '', 0],
        '/headers' => ["{$ok}\r\n{$request}", '', 0],
        '/zip' => ["{$ok}Content-Encoding: gzip\r\n\r\n" . gzencode('{}'), '', 0],
        default => ["\0nonsense\r\n\r\n", '', 0],
    };
    if (str_starts_with($request, 'GET /slow-redirect')) {
        usleep(300_000);
    }

    $sent = @fwrite($player, $start);

    while ($more !== '' && $sent !== false) {
        usleep($pause);
        $sent = @fwrite($player, $more);
    }

    if (str_starts_with($request, 'GET /quiet')) {
        // Waits until the player hangs up.
        fread($player, 1);
    }

    fclose($player);
    echo "hung up\n";
}
