# pipe/framework

A minimal file-based PHP framework. Every PHP file in `pages/` is a URL, and every PHP file in `commands/`
is a command line. That's all it does.

The framework is one file of functions, [src/run.php](src/run.php), and its only dependency is
[pipe/router](https://github.com/pipephp/router). It sets up no sessions, database, config or
request/response objects. Install what a project needs and use it in your pages:

| Package | Gives you |
|---|---|
| [pipe/request](https://github.com/pipephp/request) | `request()->get('q')`, `->post()`, `->json()`, `->header()` |
| [pipe/response](https://github.com/pipephp/response) | `response()->json([...])->send()`, `->redirect('/login')->send()` |
| [pipe/config](https://github.com/pipephp/config) | `Pipe\config('app.name')` and PHP config files |
| [pipe/session](https://github.com/pipephp/session) | lazy, secure sessions |
| [pipe/sql](https://github.com/pipephp/sql) | lazy PDO access |
| [pipe/view](https://github.com/pipephp/view) | PHP templates and layouts |

Requires PHP 8.2 or newer.

## Quick start

```text
my-app/
├── public/index.php      the web server's document root
├── pages/index.php       → /
└── composer.json
```

```php
<?php // public/index.php
require dirname(__DIR__) . '/vendor/autoload.php';

return Pipe\run(dirname(__DIR__) . '/pages');
```

```php
<h1>Hello PipePHP!</h1>
```

`pages/index.php` above is a complete page.

Expose only `public/` to the web server (any name works: `public_html/`, `htdocs/`). Anything you need before
the pages run, such as loading config or connecting a database, goes before `Pipe\run()`.

- **PHP's built-in server** (`php -S localhost:8000 -t public public/index.php`) sends every request to
  `index.php`. For a real file in the document root, `Pipe\run()` returns `false`; `return` it, and the server
  sends the file itself. Apache and nginx serve files before PHP runs.
- **On the command line** `Pipe\run()` does nothing, so a setup file that ends with it can be shared with
  scripts and commands.

## Routing

| File | URL | `$params` |
|---|---|---|
| `pages/index.php` | `/` | |
| `pages/about.php` | `/about` (and `/about/`) | |
| `pages/users/index.php` | `/users` | |
| `pages/users/[id].php` | `/users/123` | `id => "123"` |
| `pages/users/[id]/edit.php` | `/users/123/edit` | `id => "123"` |
| `pages/articles/[slug],[id].html.php` | `/articles/hello-world,123.html` | `slug => "hello-world", id => "123"` |
| `pages/feed.xml.php` | `/feed.xml` | |
| `pages/docs/[...path].php` | `/docs/a/b/c` | `path => "a/b/c"` |

- **Legacy URLs** work as they are. `pages/folder/[article].html.php` answers
  `/folder/article-title,234,53453,sort,443.html?dir=2`. The query string never affects routing.
- **Precedence:** static pages beat `[param]` pages, which beat `[...catch-all]` pages. pipe/router decides the details, the same way every time.
  If `users.php` and `users/index.php` both exist, `users/index.php` wins.
- **Matching** is case-sensitive. Each URL segment is decoded once.
  - URLs with `..` segments, an encoded `/` or `\`, or control characters such as NUL are 404.
  - A parameter can never contain a path separator.
- **Never pages:**
  - `pages/404.php` and `pages/500.php`
  - hidden files
  - non-PHP files
  - symlinks that lead outside `pages/`

  Pages run only from the list built by scanning `pages/`. A URL is never used as a file path.

## URLs

Never write a page's URL by hand. `Pipe\url()` builds it from the page's file name in `pages/`, without `.php`:

```php
Pipe\url('index')                                               // /
Pipe\url('users/[id]/edit', ['id' => 5])                        // /users/5/edit
Pipe\url('articles/[slug],[id].html', ['slug' => 'hi', 'id' => 42])  // /articles/hi,42.html
Pipe\url('docs/[...path]', ['path' => 'guide/routing'])         // /docs/guide/routing
Pipe\url('search', query: ['q' => 'a&b'])                       // /search?q=a%26b
```

- **Checked.** The URL is read back by the router before it is returned. If it would not reach that exact page with
  exactly these parameters, `url()` throws `InvalidArgumentException`. That happens when the page was renamed or
  deleted, a parameter is missing or unknown, or a value cannot survive the trip: empty, `..`, a control
  character, or a `,` in `[slug],[id]` that the router would split elsewhere. A broken link fails on the first
  render, not with a 404 for the visitor.
- **Encoded.** Values are percent-encoded; a `[...catch-all]` keeps its `/`.
- **Commands too.** `Pipe\run()` names the pages directory even on the command line, so a command can build links
  for emails: `getenv('APP_URL') . Pipe\url(...)`. `url()` throws `LogicException` before `Pipe\run()` was called.
- Paths only, from the site root: no domain, no sub-folder installs.

## Pages

A page is a plain PHP file. Its only variable is `$params`. Echo output, set headers, and use any installed package:

```php
<?php // pages/users/[id].php
$user = db()->query('SELECT * FROM users WHERE id = ?', [$params['id']])->first(); // your own helper
?>
<h1><?= htmlspecialchars($user->name) ?></h1>
```

- **Methods.** Every HTTP method reaches the page; check `$_SERVER['REQUEST_METHOD']` or `request()->method()`.
- **HEAD** requests get the headers without a body.
- **Escaping.** Output is never escaped for you. Use `htmlspecialchars()`.

## Commands

`Pipe\command($commands, $argv)` runs a command line the way `Pipe\run()` serves a URL, and returns the exit code:

```php
#!/usr/bin/env php
<?php // pipe
require __DIR__ . '/vendor/autoload.php';

exit(Pipe\command(__DIR__ . '/commands', $argv));
```

| File | Command | `$args` |
|---|---|---|
| `commands/hello.php` | `php pipe hello world` | `['world']` |
| `commands/user/create.php` | `php pipe user:create admin s3cret` | `['admin', 's3cret']` |

```php
<?php // Greet someone: pipe hello [name]

echo 'Hello, ' . ($args[0] ?? 'world') . "!\n";
```

- **Listing.** `php pipe` lists every command; a `//` comment on the file's first line is its description.
- **Failing.** `exit(3)` ends with code 3. An exception goes to stderr and ends with code 1. An unknown command
  prints the list to stderr and ends with code 1. Cron sees all of these.
- **Cron.** Paths come from `__DIR__`, so `php /var/www/app/pipe report:daily` works from any directory.
- **Safety.** Like pages, commands come only from the list built by scanning `commands/`; hidden files and symlinks
  that lead outside are never commands. A command name is never used as a file path.

## Errors

- **404:** `pages/404.php` if it exists, otherwise `<h1>404 Not Found</h1>`, with status 404. The page can set another status.
- **500:** when a page throws, including PHP errors:
  1. The error goes to PHP's error log.
  2. The page's output and headers are discarded.
  3. `pages/500.php` runs if it exists; otherwise `<h1>500 Internal Server Error</h1>` is shown.

  `Pipe\run($pages, debug: true)` shows the exception and stack trace instead. Never use that in production.

## Tests

`vendor/bin/pest` runs the fixture apps in `tests/fixtures` on PHP's built-in server. From the PipePHP workspace, run `./dev test framework`.
