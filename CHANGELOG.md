# Changelog

All notable changes to `pipe/framework`.

## v0.1.0 — 2026-12-02

### Added
- `Pipe\run($pages, $debug)`: file-based routing through pipe/router (`[param]`, several parameters per name, literal suffixes such as `.html`, `[...catch-all]`), optional `pages/404.php` and `pages/500.php`, debug output.
- `Pipe\pages($dir)`: the route table of a pages directory. `Pipe\page($file, $params)`: run one page.
- Only pipe/router is required; the other PipePHP packages are optional.
