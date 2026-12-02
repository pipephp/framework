<?php

use function Pipe\commands;

/**
 * Pipe\command() through the fixture runner tests/fixtures/cli/pipe, run as a process.
 */

$list = <<<TXT
    Usage: pipe <command> [args...]

    Commands:
      boom
      fail
      hello        Greet someone: pipe hello [name]
      scope
      user:create  Create a user: pipe user:create <name> <password>

    TXT;

it('lists the commands with their descriptions', function () use ($list) {
    expect(pipe())->toBe([0, $list, '']);
});

it('runs commands/<name>.php with $args', function () {
    expect(pipe('hello'))->toBe([0, "Hello, world!\n", ''])
        ->and(pipe('hello', 'cron'))->toBe([0, "Hello, cron!\n", ''])
        ->and(pipe('user:create', 'admin', 's3cret'))->toBe([0, "[\"admin\",\"s3cret\"]\n", '']);
});

it('gives commands $args and nothing else', function () {
    expect(pipe('scope'))->toBe([0, "args\n", '']);
});

it('answers unknown commands on stderr with exit code 1', function (string $name) use ($list) {
    expect(pipe($name))->toBe([1, '', "Unknown command: $name\n\n$list"]);
})->with(['nope', 'hello.php', 'user', 'user/create', '../pipe', '.hidden', '.cache:hook', 'notes', 'Hello']);

it('passes on the exit code of a command', function () {
    expect(pipe('fail'))->toBe([3, '', '']);
});

it('reports an exception on stderr with exit code 1', function () {
    [$code, $out, $err] = pipe('boom');

    expect([$code, $out])->toBe([1, ''])
        ->and($err)->toStartWith('RuntimeException: command <failed>')->toContain('boom.php:2');
});

it('maps command files to names', function () {
    $dir = temp_dir(array_fill_keys(['hello.php', 'user/create.php', 'db/seed/all.php', '.x.php', 'a.txt'], '<?php'));

    expect(array_keys(commands($dir)))->toBe(['db:seed:all', 'hello', 'user:create']);
});

it('makes Pipe\run() do nothing on the command line', function () {
    $code = 'require "vendor/autoload.php"; var_dump(Pipe\run("/no/such/pages"));';
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out, $status);

    expect([$status, implode("\n", $out)])->toBe([0, 'NULL']);
});
