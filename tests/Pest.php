<?php

/** A throwaway directory with the given files (path => contents), removed after the run. */
function temp_dir(array $files = []): string
{
    static $dirs = [];
    if ($dirs === []) {
        register_shutdown_function(function () use (&$dirs) {
            foreach ($dirs as $dir) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        });
    }

    $dir = sys_get_temp_dir() . '/pipe-framework-' . bin2hex(random_bytes(6));
    mkdir($dir);
    foreach ($files as $name => $contents) {
        is_dir(dirname("$dir/$name")) || mkdir(dirname("$dir/$name"), 0777, true);
        file_put_contents("$dir/$name", $contents);
    }

    return $dirs[] = $dir;
}

/**
 * HTTP request to a fixture app (tests/fixtures/<app>, web root public/ or public_html/) served by PHP's built-in server, started once per app.
 *
 * @return array{0: int, 1: array<string, list<string>>, 2: string} status, lower-cased headers, body
 */
function http(string $method, string $target, array $headers = [], string $body = '', string $app = 'app'): array
{
    static $ports = [];

    if (!isset($ports[$app])) {
        $port = $ports[$app] = random_int(20000, 40000);
        $dir = __DIR__ . "/fixtures/$app";
        $root = is_dir("$dir/public") ? "$dir/public" : "$dir/public_html";
        $cmd = [PHP_BINARY, '-d', 'output_buffering=0', '-S', "127.0.0.1:$port", '-t', $root, "$root/index.php"];
        $proc = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        register_shutdown_function(fn () => proc_terminate($proc));
        set_error_handler(fn () => true); // connection refused while the server boots
        for ($i = 0; $i < 50 && !fsockopen('127.0.0.1', $port); $i++) {
            usleep(100_000);
        }
        restore_error_handler();
    }

    $socket = fsockopen('127.0.0.1', $ports[$app], $errno, $errstr, 5);
    $lines = array_merge(["$method $target HTTP/1.0", 'Host: localhost'], $headers, ['Content-Length: ' . strlen($body), 'Connection: close']);
    fwrite($socket, implode("\r\n", $lines) . "\r\n\r\n" . $body);
    $raw = stream_get_contents($socket);
    fclose($socket);

    [$head, $content] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');
    $headLines = explode("\r\n", $head);
    $parsed = [];
    foreach (array_slice($headLines, 1) as $line) {
        [$name, $value] = array_map('trim', explode(':', $line, 2));
        $parsed[strtolower($name)][] = $value;
    }

    return [(int) explode(' ', $headLines[0])[1], $parsed, $content];
}

/** Status and body of a GET request. */
function get(string $target, string $app = 'app'): array
{
    [$status, , $body] = http('GET', $target, app: $app);

    return [$status, $body];
}

/**
 * Run the fixture command runner tests/fixtures/cli/pipe from another directory, as cron does.
 *
 * @return array{0: int, 1: string, 2: string} exit code, stdout, stderr
 */
function pipe(string ...$args): array
{
    $proc = proc_open([PHP_BINARY, __DIR__ . '/fixtures/cli/pipe', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, sys_get_temp_dir());
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);

    return [proc_close($proc), $out, $err];
}
