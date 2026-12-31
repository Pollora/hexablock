<?php

declare(strict_types=1);

/*
 * The views of the blocks, and the example of the README that new blocks copy: requested directly over HTTP (outside
 * WordPress), a render.php must stop before it prints or calls anything.
 */

/** @return array<string, array{string}> */
function renderFiles(): array
{
    $root = dirname(__DIR__, 2);
    $files = [
        ...glob($root.'/tests/Fixtures/*/*/render.php') ?: [],
        ...glob($root.'/resources/views/blocks/*/render.php') ?: [],
    ];

    return array_combine(
        array_map(fn (string $file): string => substr($file, strlen($root) + 1), $files),
        array_map(fn (string $file): array => [$file], $files),
    );
}

it('prints nothing when requested outside WordPress', function (string $file): void {
    $output = [];
    exec(escapeshellarg(PHP_BINARY).' -d display_errors=1 '.escapeshellarg($file).' 2>&1', $output, $status);

    expect($status)->toBe(0)
        ->and($output)->toBe([]);
})->with(renderFiles());

it('gives new blocks a render.php that exits outside WordPress', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');

    expect(preg_match('~```php\n(<\?php.*?render\.php.*?)```~s', $readme, $example))->toBe(1)
        ->and($example[1])->toContain("defined('ABSPATH') || exit;");
});
