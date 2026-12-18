<?php

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Pollora\HexaBlock\Core\Blocks as CoreBlocks;
use Pollora\HexaBlock\Core\Domain\Exceptions\InvalidOverridableBlockException;
use Pollora\HexaBlock\Core\Infrastructure\Editor\RenderCallback;
use Pollora\HexaBlock\Plugin\Engine;

beforeEach(function (): void {
    Functions\when('did_action')->justReturn(0);
});

it('starts the core once, however many times it is asked to', function (): void {
    Filters\expectAdded('rest_request_before_callbacks')->once();
    Actions\expectAdded('init')->once();

    $engine = new Engine;
    expect($engine->isListening())->toBeFalse();

    $engine->listen();
    $engine->listen();

    expect($engine->isListening())->toBeTrue();
});

it('hooks the merge of block metadata into WordPress once, without starting the editor', function (): void {
    Filters\expectAdded('block_type_metadata')->once()->with(Mockery::type('array'), 9);
    Filters\expectAdded('rest_request_before_callbacks')->never();

    $engine = new Engine;
    expect($engine->isMergingMetadata())->toBeFalse();

    $engine->mergeMetadata();
    $engine->mergeMetadata();

    expect($engine->isMergingMetadata())->toBeTrue()
        ->and($engine->isListening())->toBeFalse();
});

it('keeps the metadata hooks a theme or another plugin booted first', function (): void {
    $booted = CoreBlocks::boot();
    Filters\expectAdded('block_type_metadata')->never();

    (new Engine)->mergeMetadata();

    expect(CoreBlocks::boot())->toBe($booted);
});

it('depends on the editor runtime of the core by its handle', function (): void {
    expect(Engine::EDITOR_HANDLE)->toBe('hexablock-block-editor');
});

it('registers a block from its directory with the render callback of the core', function (): void {
    $registered = [];
    Functions\when('register_block_type')->alias(function (string $directory, array $args) use (&$registered): bool {
        $registered[] = [$directory, $args];

        return true;
    });

    $engine = new Engine;
    $engine->registerBlock('hexablock/card', '/plugin/resources/views/blocks/card');

    expect($engine->isListening())->toBeTrue()
        ->and($registered)->toHaveCount(1)
        ->and($registered[0][0])->toBe('/plugin/resources/views/blocks/card')
        ->and($registered[0][1]['render_callback'])->toBeInstanceOf(RenderCallback::class);
});

it('registers every block with the same engine', function (): void {
    Filters\expectAdded('rest_request_before_callbacks')->once();
    Functions\when('register_block_type')->justReturn(true);

    $engine = new Engine;
    $engine->registerBlock('hexablock/card', '/blocks/card');
    $engine->registerBlock('hexablock/grid', '/blocks/grid');
});

it('refuses a name that is not a block name', function (): void {
    Functions\expect('register_block_type')->never();

    (new Engine)->registerBlock('card', '/blocks/card');
})->throws(InvalidOverridableBlockException::class);
