<?php

use function Pipe\pages;

it('turns page files into router patterns', function () {
    $dir = temp_dir(array_fill_keys([
        'index.php', 'about.php', 'users/index.php', 'users/create.php', 'users/[id].php', 'users/[id]/edit.php',
        'articles/[slug],[id].html.php', 'feed.xml.php', 'docs/[...path].php', 'blog/index/index.php',
    ], '<?php'));

    expect(array_map(fn ($file) => substr($file, strlen(realpath($dir)) + 1), pages($dir)))->toBe([
        '/about' => 'about.php',
        '/articles/{slug},{id}.html' => 'articles/[slug],[id].html.php',
        '/blog/index' => 'blog/index/index.php',
        '/docs/{...path}' => 'docs/[...path].php',
        '/feed.xml' => 'feed.xml.php',
        '/' => 'index.php',
        '/users/{id}' => 'users/[id].php',
        '/users/{id}/edit' => 'users/[id]/edit.php',
        '/users/create' => 'users/create.php',
        '/users' => 'users/index.php',
    ]);
});

it('skips error pages, hidden files and other files', function () {
    $dir = temp_dir(array_fill_keys(['404.php', '500.php', 'x/404.php', '.hidden.php', '.git/x.php', 'notes.txt', 'style.css'], '<?php'));

    expect(array_keys(pages($dir)))->toBe(['/x/404']);
});

it('ignores symlinks that lead outside the pages directory', function () {
    $outside = temp_dir(['evil.php' => '<?php']);
    $dir = temp_dir(['index.php' => '<?php']);
    symlink("$outside/evil.php", "$dir/evil.php");

    expect(array_keys(pages($dir)))->toBe(['/']);
});

it('lets users/index.php win over users.php', function () {
    $dir = temp_dir(['users.php' => '<?php', 'users/index.php' => '<?php']);

    expect(pages($dir))->toBe(['/users' => realpath("$dir/users/index.php")]);
});

it('requires the directory to exist', function () {
    pages('/nonexistent/pages');
})->throws(InvalidArgumentException::class);
