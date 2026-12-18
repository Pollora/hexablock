<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\HexaBlock\Plugin\Blocks;
use Pollora\HexaBlock\Plugin\Engine;
use Pollora\HexaBlock\Plugin\Tests\Unit\Support\TemporaryDirectory;

beforeEach(function (): void {
    WP_Block_Type_Registry::get_instance()->reset();
    Functions\when('did_action')->justReturn(0);

    $this->blocks = new TemporaryDirectory;
    $this->registered = [];
    $this->warnings = [];

    Functions\when('register_block_type')->alias(function (string $directory): bool {
        $this->registered[] = basename($directory);

        return true;
    });
    Functions\when('wp_trigger_error')->alias(function (string $function, string $message): void {
        $this->warnings[] = $message;
    });
});

afterEach(function (): void {
    $this->blocks->remove();
});

/** The block.json of a block of the collection, which names the shared editor script. */
function block(string $name, array $more = []): string
{
    return json_encode(['name' => $name, 'editorScript' => 'hexablock-editor', ...$more], JSON_THROW_ON_ERROR);
}

it('registers each folder that holds a block.json, in the order of the folder names', function (): void {
    $this->blocks->write('grid/block.json', block('hexablock/grid'));
    $this->blocks->write('accordion/block.json', block('hexablock/accordion'));
    $this->blocks->write('notes/readme.md', 'not a block');
    $this->blocks->write('stray.json', block('hexablock/stray'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['accordion', 'grid'])
        ->and($this->warnings)->toBe([]);
});

it('registers nothing when the folder is empty or missing', function (string $directory): void {
    (new Blocks($directory, new Engine))->register();

    expect($this->registered)->toBe([])
        ->and($this->warnings)->toBe([]);
})->with([
    'empty folder' => fn (): string => $this->blocks->path,
    'missing folder' => fn (): string => $this->blocks->path.'/missing',
]);

it('reads a folder whose path holds glob characters', function (): void {
    $this->blocks->write('[project]/card/block.json', block('hexablock/card'));

    (new Blocks($this->blocks->path.'/[project]', new Engine))->register();

    expect($this->registered)->toBe(['card']);
});

it('follows a block folder that is a symbolic link', function (): void {
    $elsewhere = new TemporaryDirectory;
    $elsewhere->write('card/block.json', block('hexablock/card'));
    symlink($elsewhere->path.'/card', $this->blocks->path.'/card');

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card']);
    $elsewhere->remove();
});

it('leaves a block whose name is already registered to the plugin that registered it', function (): void {
    WP_Block_Type_Registry::get_instance()->register('hexablock/card');
    $this->blocks->write('card/block.json', block('hexablock/card'));
    $this->blocks->write('grid/block.json', block('hexablock/grid'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['grid'])
        ->and($this->warnings)->toBe([]);
});

it('skips a block.json it cannot read a name from, with a debug warning', function (string $json): void {
    $this->blocks->write('broken/block.json', $json);
    $this->blocks->write('card/block.json', block('hexablock/card'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card'])
        ->and($this->warnings)->toHaveCount(1)
        ->and($this->warnings[0])->toContain('broken/block.json');
})->with([
    'invalid JSON' => '{"name": ',
    'empty file' => '',
    'a list' => '["hexablock/broken"]',
    'no name' => '{"title": "Broken"}',
    'empty name' => '{"name": ""}',
    'name not a string' => '{"name": ["hexablock/broken"]}',
]);

it('skips a block whose name the core refuses, with a debug warning', function (): void {
    $this->blocks->write('card/block.json', block('Card'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe([])
        ->and($this->warnings)->toHaveCount(1)
        ->and($this->warnings[0])->toContain('Card');
});

it('ignores a block.json at the root of the blocks folder', function (): void {
    $this->blocks->write('block.json', block('hexablock/stray'));
    $this->blocks->write('card/block.json', block('hexablock/card'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card'])
        ->and($this->warnings)->toBe([]);
});

it('accepts the shared editor script as a string or as the only item of a list', function (mixed $editorScript): void {
    $this->blocks->write('card/block.json', json_encode(['name' => 'hexablock/card', 'editorScript' => $editorScript], JSON_THROW_ON_ERROR));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card'])
        ->and($this->warnings)->toBe([]);
})->with([
    'string' => 'hexablock-editor',
    'list' => [['hexablock-editor']],
]);

it('refuses a block whose editor script is not the shared one, with a debug warning', function (?string $json): void {
    $this->blocks->write('legacy/block.json', $json ?? '{"name": "hexablock/legacy"}');
    $this->blocks->write('card/block.json', block('hexablock/card'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card'])
        ->and($this->warnings)->toHaveCount(1)
        ->and($this->warnings[0])->toContain('legacy/block.json')->toContain('hexablock-editor');
})->with([
    'no editor script' => null,
    'a file of its own' => '{"name": "hexablock/legacy", "editorScript": "file:./index.js"}',
    'another handle' => '{"name": "hexablock/legacy", "editorScript": "acme-editor"}',
    'the shared one and another' => '{"name": "hexablock/legacy", "editorScript": ["hexablock-editor", "acme-editor"]}',
    'an empty list' => '{"name": "hexablock/legacy", "editorScript": []}',
    'not a string' => '{"name": "hexablock/legacy", "editorScript": 1}',
]);

it('refuses a block that has an index file, with a debug warning', function (string $index): void {
    $this->blocks->write('legacy/block.json', block('hexablock/legacy'));
    $this->blocks->write('legacy/'.$index, '');
    $this->blocks->write('card/block.json', block('hexablock/card'));

    (new Blocks($this->blocks->path, new Engine))->register();

    expect($this->registered)->toBe(['card'])
        ->and($this->warnings)->toHaveCount(1)
        ->and($this->warnings[0])->toContain('legacy/'.$index);
})->with(['index.js', 'index.jsx', 'index.ts', 'index.tsx']);
