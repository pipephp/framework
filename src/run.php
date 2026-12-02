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
 *     return Pipe\run(dirname(__DIR__) . '/pages');
 *
 * Under PHP's built-in server it returns false for a real file in the document root: return that
 * from index.php and the server sends the file itself. On the command line it does nothing, so
 * scripts and the command runner can share the setup file that calls it.
 */
function run(string $pages, bool $debug = false): ?bool
{
    pages_dir($pages); // for url(), on the command line too

    if (PHP_SAPI === 'cli') {
        return null;
    }
    if (PHP_SAPI === 'cli-server' && is_static_file()) {
        return false;
    }

    $level = ob_get_level();
    ob_start(); // nothing leaves before the page finished, so a failure can still become a clean 500

    try {
        $route = router($pages)->resolve($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');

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

    return null;
}

/**
 * The URL of a page, from its file name in the pages directory (without .php) and its parameters:
 *
 *     Pipe\url('users/[id]/edit', ['id' => 5])                    // /users/5/edit
 *     Pipe\url('index')                                           // /
 *     Pipe\url('search', query: ['q' => 'a&b'])                   // /search?q=a%26b
 *
 * Values are percent-encoded; a [...catch-all] keeps its slashes. The URL is read back by the router
 * before it is returned: when it would not lead to this page with exactly these parameters (no such
 * page, a missing or unknown parameter, a value the router cannot read back), url() throws.
 *
 * @param array<string, string|int|float|\Stringable> $params
 * @param array<string, mixed> $query added with http_build_query()
 * @throws \LogicException before run() named the pages directory
 * @throws \InvalidArgumentException when the URL would not lead back to the page
 */
function url(string $page, array $params = [], array $query = []): string
{
    $dir = pages_dir() ?? throw new \LogicException('Call Pipe\\run($pages) before Pipe\\url().');
    $file = str_contains($page, "\0") ? false : realpath("$dir/$page.php");
    if ($file === false) {
        throw new \InvalidArgumentException("Pipe\\url(): there is no page $page.");
    }

    $left = $params;
    $path = preg_replace_callback('~\{(\.\.\.)?([^{}/]*)\}~', function (array $m) use ($page, &$left): string {
        if (!array_key_exists($m[2], $left)) {
            throw new \InvalidArgumentException("Pipe\\url('$page') needs the parameter {$m[2]}.");
        }
        $value = $left[$m[2]];
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            throw new \InvalidArgumentException("Pipe\\url('$page'): the parameter {$m[2]} must be a string or a number.");
        }
        unset($left[$m[2]]);

        return $m[1] === '' ? rawurlencode((string) $value) : implode('/', array_map('rawurlencode', explode('/', (string) $value)));
    }, pattern("$page.php"));
    if ($left !== []) {
        throw new \InvalidArgumentException("Pipe\\url('$page') has no parameter " . implode(', ', array_keys($left)) . '.');
    }

    $route = router($dir)->resolve('GET', $path);
    $args = $route->args;
    $expected = array_map(fn ($value) => (string) $value, $params);
    ksort($args);
    ksort($expected);
    if ($route->resolution !== Router::FOUND || $route->handler !== $file || $args !== $expected) {
        throw new \InvalidArgumentException("Pipe\\url('$page'): $path would not lead back to this page with these parameters.");
    }

    return $query === [] ? $path : $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Run a command line: $argv[1] picks a file in $commands, the file runs with $args, the rest of $argv.
 * Returns the exit code. Without a command it lists them all.
 *
 *     // pipe: php pipe user:create admin   runs commands/user/create.php with $args = ['admin']
 *     require __DIR__ . '/bootstrap.php';
 *     exit(Pipe\command(__DIR__ . '/commands', $argv));
 *
 * A command fails with exit(<code>) or by throwing: the exception goes to stderr, the exit code is 1.
 */
function command(string $commands, array $argv): int
{
    $list = commands($commands);
    $name = (string) ($argv[1] ?? '');

    if ($name === '' || !isset($list[$name])) {
        $width = max(array_map('strlen', array_keys($list)) ?: [0]);
        $help = 'Usage: ' . basename((string) ($argv[0] ?? 'pipe')) . " <command> [args...]\n\nCommands:\n";
        foreach ($list as $command => $file) {
            $help .= rtrim('  ' . str_pad($command, $width) . '  ' . description($file)) . "\n";
        }
        if ($name === '') {
            echo $help;
            return 0;
        }
        fwrite(STDERR, "Unknown command: $name\n\n$help");
        return 1;
    }

    try {
        (static function (): void {
            $args = func_get_arg(1);
            require func_get_arg(0);
        })($list[$name], array_values(array_slice($argv, 2)));
    } catch (Throwable $e) {
        fwrite(STDERR, $e . "\n");
        return 1;
    }

    return 0;
}

/**
 * Every command in $dir as name => file: hello.php is "hello", user/create.php is "user:create".
 * Hidden files and files outside $dir (symlinks) are not commands.
 */
function commands(string $dir): array
{
    $commands = [];
    foreach (php_files($dir) as $name => $file) {
        $commands[str_replace('/', ':', substr($name, 0, -4))] = $file;
    }

    return $commands;
}

/** The first line of a command file when it is a // comment: its description in the list. @internal */
function description(string $file): string
{
    preg_match('~\A<\?php\s*//[ \t]*(.*)~', (string) file_get_contents($file), $m);

    return trim($m[1] ?? '');
}

/** True when the built-in server's request is a real file in its document root (not the router script). @internal */
function is_static_file(): bool
{
    $root = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
    $file = $root === false || str_contains($path, "\0") ? false : realpath($root . $path);

    return $file !== false && is_file($file) && str_starts_with($file, "$root/")
        && $file !== realpath(get_included_files()[0]); // the router script (index.php) itself: SCRIPT_FILENAME is the requested file here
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
    $files = php_files($dir);
    unset($files['404.php'], $files['500.php']);

    $pages = [];
    foreach ($files as $name => $file) {
        $pages[pattern($name)] = $file;
    }

    return $pages;
}

/** The pipe/router pattern of a page file name: users/[id].php is /users/{id}. @internal */
function pattern(string $name): string
{
    return '/' . preg_replace(['~\.php$~', '~(^|/)index$~', '~\[(\.\.\.)?([^\[\]/]*)\]~'], ['', '', '{$1$2}'], $name);
}

/** pipe/router loaded with the pages of $dir, built once per request or command. @internal */
function router(string $dir): Router
{
    static $routers = [];
    if (!isset($routers[$dir])) {
        $routers[$dir] = new Router();
        foreach (pages($dir) as $pattern => $file) {
            $routers[$dir]->any($pattern, $file);
        }
    }

    return $routers[$dir];
}

/** The pages directory named by run(), for url(). @internal */
function pages_dir(?string $set = null): ?string
{
    static $dir = null;

    return $dir = $set ?? $dir;
}

/**
 * Every PHP file in $dir as relative name => real path, sorted by name. Hidden files and files
 * outside $dir (symlinks) are left out.
 *
 * @internal
 */
function php_files(string $dir): array
{
    $root = realpath($dir);
    if ($root === false) {
        throw new \InvalidArgumentException("Directory $dir does not exist.");
    }

    $files = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = substr($file->getPathname(), strlen($root) + 1);
        if (str_ends_with($name, '.php') && !str_contains("/$name", '/.') && str_starts_with((string) $file->getRealPath(), "$root/")) {
            $files[$name] = $file->getRealPath();
        }
    }
    ksort($files); // same order on every system: users/index.php wins over users.php

    return $files;
}
