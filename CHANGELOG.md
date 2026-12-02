# Changelog

All notable changes to `pipe/framework`.

## v0.3.0 — 2026-12-02

### Added
- `Pipe\url($page, $params, $query)`: the URL of a page from its file name (`users/[id]` → `/users/5`). Values are percent-encoded, a catch-all keeps its slashes. The URL is read back by the router before it is returned; if it would not reach that page with exactly these parameters, `url()` throws `InvalidArgumentException`.

### Changed
- `Pipe\run()` remembers its pages directory, also on the command line, for `url()`; the page list and router are built once per request.

## v0.2.0 — 2026-12-02

### Added
- `Pipe\command($commands, $argv)`: runs `commands/<name>.php` (`user:create` is `commands/user/create.php`) with `$args`, lists the commands with their first-line `//` descriptions, and returns the exit code (1 for an unknown command or an exception, on stderr).
- `Pipe\commands($dir)`: the command table of a commands directory.
- `Pipe\run()` under PHP's built-in server returns `false` for a real file in the document root (found through `DOCUMENT_ROOT`, so any web root name works); `return` it from `index.php` to serve the file.

### Changed
- `Pipe\run()` does nothing on the command line (returns `null`), so a setup file ending with it can be shared with commands and scripts. Its return type is `?bool` (was `void`).

## v0.1.0 — 2026-12-02

### Added
- `Pipe\run($pages, $debug)`: file-based routing through pipe/router (`[param]`, several parameters per name, literal suffixes such as `.html`, `[...catch-all]`), optional `pages/404.php` and `pages/500.php`, debug output.
- `Pipe\pages($dir)`: the route table of a pages directory. `Pipe\page($file, $params)`: run one page.
- Only pipe/router is required; the other PipePHP packages are optional.
