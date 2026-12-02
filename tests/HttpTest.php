<?php

/**
 * The fixture apps in tests/fixtures, served by PHP's built-in server through Pipe\run():
 * "app" has custom 404/500 pages, "bare" has none, "debug" runs with debug: true.
 */

describe('routing', function () {
    it('maps files to URLs', function (string $url, string $body) {
        expect(get($url))->toBe([200, $body]);
    })->with([
        ['/', "<h1>Hello PipePHP!</h1>\n"],
        ['/about', 'about'],
        ['/about/', 'about'],
        ['/users', 'users index'],
        ['/users/create', 'users create'],
        ['/users/123', 'user 123'],
        ['/blog/my-post', 'blog my-post'],
        ['/blog/caf%C3%A9', 'blog café'],
        ['/blog/100%2525', 'blog 100%25'],
        ['/articles/hello-world,123.html', '{"slug":"hello-world","id":"123"}'],
        ['/articles/article-42', '{"id":"42"}'],
        ['/feed.xml', '<feed/>'],
        ['/folder/inside/a/folder/article-title,234234234,53453,255,sort,443.html?dir=2', 'article-title,234234234,53453,255,sort,443 dir=2'],
        ['/docs/intro', 'docs intro'],
        ['/docs/guide/routing/basics', '{"path":"guide\/routing\/basics"}'],
        ['/about?page=/users/1', 'about'],
    ]);

    it('answers 404 for everything else', function (string $url) {
        expect(get($url)[0])->toBe(404);
    })->with(['/nope', '/About', '/feed', '/docs', '/users/1/2', '/index', '/404', '/500', '/articles/no-comma.html']);

    it('leaves headers to the page', function () {
        expect(http('GET', '/about')[1]['content-type'])->toBe(['text/html; charset=UTF-8']);
        expect(http('GET', '/feed.xml')[1]['content-type'])->toBe(['application/xml']);
    });
});

describe('pages', function () {
    it('get $params and nothing else', function () {
        expect(get('/scope'))->toBe([200, 'params']);
    });

    it('handle every method in one file', function (string $method) {
        [$status, , $body] = http($method, '/method');
        expect([$status, $body])->toBe([200, $method === 'HEAD' ? '' : $method]);
    })->with(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']);

    it('can use optional packages such as pipe/request and pipe/response', function () {
        [$status, $headers, $body] = http('PUT', '/packages?id=7', ['Content-Type: application/json'], '{"a":1}');
        expect($status)->toBe(201);
        expect($headers['content-type'])->toBe(['application/json']);
        expect(json_decode($body, true))->toBe(['method' => 'PUT', 'json' => ['a' => 1], 'id' => '7']);
    });

    it('send HEAD responses without a body', function () {
        [$status, $headers, $body] = http('HEAD', '/');
        expect([$status, $headers['content-type'], $body])->toBe([200, ['text/html; charset=UTF-8'], '']);
    });
});

describe('errors', function () {
    it('uses pages/404.php with status 404', function () {
        expect(get('/nope'))->toBe([404, 'custom 404 404']);
    });

    it('lets a page set its own status', function () {
        expect(get('/gone'))->toBe([410, 'gone']);
    });

    it('uses pages/500.php and drops the failed page output and headers', function () {
        [$status, $headers, $body] = http('GET', '/leak');
        expect([$status, $body])->toBe([500, 'custom 500']);
        expect($headers)->not->toHaveKey('x-leak');
    });

    it('has built-in pages that reveal nothing', function () {
        expect(get('/nope', 'bare'))->toBe([404, '<h1>404 Not Found</h1>']);
        expect(get('/boom', 'bare'))->toBe([500, '<h1>500 Internal Server Error</h1>']);
    });

    it('shows the exception in debug mode', function () {
        [$status, $body] = get('/boom', 'debug');
        expect($status)->toBe(500);
        expect($body)->toContain('LogicException')->toContain('&lt;b&gt;debug failure&lt;/b&gt;')->toContain('boom.php:1');
    });
});

describe('security', function () {
    it('never runs files outside pages/', function (string $url) {
        [$status, $body] = get($url);
        expect($status)->toBeGreaterThanOrEqual(400);
        expect($body)->not->toContain('<?php')->not->toContain('vendor');
    })->with([
        '/../public/index.php', '/%2e%2e/%2e%2e/public/index', '/..%2Fpublic%2Findex', '/users/..%2F..%2Fpublic',
        '/pages/index.php', '/vendor/autoload.php', '/index.php/../../pages/index.php',
    ]);

    it('keeps separators and NUL out of parameters', function (string $url) {
        expect(get($url)[0])->toBe(404);
    })->with(['/users/a%2Fb', '/users/a%5Cb', '/users/a%00b', '/users/%2e%2e']);

    it('decodes parameters exactly once', function () {
        expect(get('/blog/%252e%252e'))->toBe([200, 'blog %2e%2e']);
    });

    it('serves static files from public/', function () {
        [$status, $body] = get('/assets/app.css');
        expect([$status, trim($body)])->toBe([200, 'body { color: red }']);
    });

    it('serves static files from any web root, under the built-in server', function () {
        [$status, $headers, $body] = http('GET', '/style.css', app: 'site');
        expect([$status, $headers['content-type'][0], trim($body)])->toBe([200, 'text/css; charset=UTF-8', 'h1 { color: green }']);
        expect(get('/', 'site'))->toBe([200, 'site home']);
    });

    it('never hands the router script or files outside the web root to the server', function (string $url) {
        [$status, $body] = get($url, 'site');
        expect($status)->toBe(404);
        expect($body)->not->toContain('<?php')->not->toContain('site home');
    })->with(['/index.php', '/../pages/index.php', '/%2e%2e/pages/index.php', '/style.css%00.txt']);
});
