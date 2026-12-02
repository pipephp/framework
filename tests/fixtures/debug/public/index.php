<?php

// PHP's built-in server: let it serve existing files in public/ directly.
if (PHP_SAPI === 'cli-server') {
    $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    $file = str_contains($path, "\0") ? false : realpath(__DIR__ . $path);
    if ($file !== false && $file !== __FILE__ && is_file($file) && str_starts_with($file, __DIR__ . '/')) {
        return false;
    }
}

require dirname(__DIR__, 4) . '/vendor/autoload.php';

Pipe\run(dirname(__DIR__) . '/pages', debug: true);
