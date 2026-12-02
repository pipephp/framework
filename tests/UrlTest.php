<?php

use function Pipe\run;
use function Pipe\url;

/**
 * Pipe\url() against the "app" fixture. Each built URL is also requested over HTTP: the page must
 * answer with exactly the parameters that went in.
 */

beforeEach(fn () => run(__DIR__ . '/fixtures/app/pages')); // on the command line run() only names the pages directory

it('fails until run() names the pages directory', function () {
    // Fresh process: in this one, run() was already called.
    $code = 'require "vendor/autoload.php"; try { Pipe\url("about"); } catch (LogicException $e) { echo $e->getMessage(); }';
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), $out);

    expect(implode('', $out))->toBe('Call Pipe\run($pages) before Pipe\url().');
});

it('builds URLs of static pages', function (string $page, string $url, string $body) {
    expect(url($page))->toBe($url)
        ->and(get($url))->toBe([200, $body]);
})->with([
    ['index', '/', "<h1>Hello PipePHP!</h1>\n"],
    ['about', '/about', 'about'],
    ['users/index', '/users', 'users index'],
    ['users/create', '/users/create', 'users create'],
    ['feed.xml', '/feed.xml', '<feed/>'],
    ['docs/intro', '/docs/intro', 'docs intro'],
]);

it('fills and encodes parameters, and the page gets them back', function (string $page, array $params, string $url, string $body) {
    expect(url($page, $params))->toBe($url)
        ->and(get($url))->toBe([200, $body]);
})->with([
    'one segment' => ['users/[id]', ['id' => 123], '/users/123', 'user 123'],
    'unicode' => ['blog/[slug]', ['slug' => 'café'], '/blog/caf%C3%A9', 'blog café'],
    'reserved characters' => ['blog/[slug]', ['slug' => 'a b&c?d#e%f'], '/blog/a%20b%26c%3Fd%23e%25f', 'blog a b&amp;c?d#e%f'],
    'two in one segment' => ['articles/[slug],[id].html', ['slug' => 'hello-world', 'id' => 42], '/articles/hello-world,42.html', '{"slug":"hello-world","id":"42"}'],
    'literal prefix' => ['articles/article-[id]', ['id' => '7'], '/articles/article-7', '{"id":"7"}'],
    'catch-all keeps slashes' => ['docs/[...path]', ['path' => 'guide/routing basics'], '/docs/guide/routing%20basics', '{"path":"guide\/routing basics"}'],
    'legacy .html URL' => ['folder/inside/a/folder/[article].html', ['article' => 'title,234,sort'], '/folder/inside/a/folder/title%2C234%2Csort.html', 'title,234,sort dir='],
]);

it('adds a query string', function () {
    $url = url('folder/inside/a/folder/[article].html', ['article' => 'x'], ['dir' => 'a&b', 'n' => 2]);

    expect($url)->toBe('/folder/inside/a/folder/x.html?dir=a%26b&n=2')
        ->and(get($url))->toBe([200, 'x dir=a&b']);
});

it('accepts numbers and Stringable values', function () {
    $id = new class () {
        public function __toString(): string
        {
            return '9';
        }
    };

    expect(url('users/[id]', ['id' => $id]))->toBe('/users/9')
        ->and(url('users/[id]', ['id' => 1.5]))->toBe('/users/1.5');
});

it('throws for pages that do not exist', function (string $page) {
    expect(fn () => url($page))->toThrow(InvalidArgumentException::class, "Pipe\\url(): there is no page $page.");
})->with(['nope', 'users/[slug]', 'about.php', "about\0"]);

it('throws for files that are not pages', function (string $page) {
    expect(fn () => url($page))->toThrow(InvalidArgumentException::class, 'would not lead back to this page');
})->with(['404', '500', '../public/index', 'users/../about']);

it('throws for a missing, unknown or unusable parameter', function (string $page, array $params, string $message) {
    expect(fn () => url($page, $params))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'missing' => ['users/[id]', [], "Pipe\\url('users/[id]') needs the parameter id."],
    'unknown' => ['users/[id]', ['id' => 1, 'page' => 2], "Pipe\\url('users/[id]') has no parameter page."],
    'unknown on a static page' => ['about', ['id' => 1], "Pipe\\url('about') has no parameter id."],
    'array' => ['users/[id]', ['id' => [1]], 'the parameter id must be a string or a number'],
]);

it('throws when the router would not read the URL back', function (string $page, array $params) {
    expect(fn () => url($page, $params))->toThrow(InvalidArgumentException::class, 'would not lead back to this page with these parameters');
})->with([
    'empty value' => ['users/[id]', ['id' => '']],
    'dot segment' => ['users/[id]', ['id' => '..']],
    'control character' => ['users/[id]', ['id' => "a\nb"]],
    'ambiguous: separator inside a value' => ['articles/[slug],[id].html', ['slug' => 'a,b', 'id' => 42]],
    'shadowed: a static page wins' => ['users/[id]', ['id' => 'create']],
    'empty catch-all segment' => ['docs/[...path]', ['path' => 'a//b']],
]);
