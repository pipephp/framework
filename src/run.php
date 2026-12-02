<?php

declare(strict_types=1);

namespace Pipe;

use Throwable;

/**
 * Serve the current request: the URL picks a file in $pages, the file runs.
 * Nothing else is set up: pages use whatever packages the project installed.
 *
 *     // public/index.php
 *     require dirname(__DIR__) . '/vendor/autoload.php';
 *     Pipe\run(dirname(__DIR__) . '/pages');
 */
function run(string $pages, bool $debug = false): void
{
    $level = ob_get_level();
    ob_start(); // nothing leaves before the page finished, so a failure can still become a clean 500

    try {
        $router = new Router();
        foreach (pages($pages) as $pattern => $file) {
            $router->any($pattern, $file);
        }
        $route = $router->resolve($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');

        if ($route->resolution === Router::FOUND) {
            page($route->handler, $route->args);
        } else {
            http_response_code(404);
            if (is_file("$pages/404.php")) {
                page("$pages/404.php");
            } else {
                echo '<h1>404 Not Found</h1>';
            }
        }
    } catch (Throwable $e) {
        while (ob_get_level() > $level + 1) {
            ob_end_clean();
        }
        ob_clean();
        error_log((string) $e);
        if (!headers_sent()) {
            header_remove();
            http_response_code(500);
        }

        try {
            if ($debug) {
                echo '<h1>500 Internal Server Error</h1><pre>' . htmlspecialchars((string) $e) . '</pre>';
            } elseif (is_file("$pages/500.php")) {
                page("$pages/500.php");
            } else {
                echo '<h1>500 Internal Server Error</h1>';
            }
        } catch (Throwable $e) {
            ob_clean();
            error_log((string) $e);
            echo '<h1>500 Internal Server Error</h1>';
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        ob_end_clean(); // headers only
    } else {
        ob_end_flush();
    }
}

/** Run a page file. Its only variable is $params, the route parameters. */
function page(string $file, array $params = []): void
{
    (static function (): void {
        $params = func_get_arg(1);
        require func_get_arg(0);
    })($file, $params);
}

/**
 * Every page in $dir as pipe/router pattern => file:
 *
 *     index.php                        /
 *     about.php                        /about
 *     users/index.php                  /users
 *     users/[id].php                   /users/{id}
 *     articles/[slug],[id].html.php    /articles/{slug},{id}.html
 *     docs/[...path].php               /docs/{...path}
 *
 * 404.php and 500.php in $dir, hidden files and files outside $dir (symlinks) are not pages.
 */
function pages(string $dir): array
{
    $root = realpath($dir);
    if ($root === false) {
        throw new \InvalidArgumentException("Pages directory $dir does not exist.");
    }

    $files = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = substr($file->getPathname(), strlen($root) + 1);
        if (str_ends_with($name, '.php') && !str_contains("/$name", '/.') && str_starts_with((string) $file->getRealPath(), "$root/")) {
            $files[$name] = $file->getRealPath();
        }
    }
    unset($files['404.php'], $files['500.php']);
    ksort($files); // same order on every system: users/index.php wins over users.php

    $pages = [];
    foreach ($files as $name => $file) {
        $route = preg_replace(['~\.php$~', '~(^|/)index$~', '~\[(\.\.\.)?([^\[\]/]*)\]~'], ['', '', '{$1$2}'], $name);
        $pages["/$route"] = $file;
    }

    return $pages;
}
