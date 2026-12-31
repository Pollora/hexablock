<?php

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Pollora\HexaBlock\Plugin\Plugin;
use Pollora\HexaBlock\Plugin\Tests\Unit\Support\TemporaryDirectory;

beforeEach(function (): void {
    (new ReflectionProperty(Plugin::class, 'instance'))->setValue(null, null);
    WP_Block_Type_Registry::get_instance()->reset();
});

afterEach(function (): void {
    (new ReflectionProperty(Plugin::class, 'instance'))->setValue(null, null);
});

it('starts on init, once, even when its main file is included twice', function (): void {
    Actions\expectAdded('init')->once()->with(Mockery::type('array'), Plugin::PRIORITY);

    $first = Plugin::boot('/plugins/hexablock/hexablock.php');
    $second = Plugin::boot('/elsewhere/hexablock/hexablock.php');

    expect($second)->toBe($first)
        ->and(Plugin::instance())->toBe($first)
        ->and($first->file())->toBe('/plugins/hexablock/hexablock.php')
        ->and($first->directory())->toBe('/plugins/hexablock');
});

it('hooks the merge of block metadata as soon as it boots, before init, once', function (): void {
    Functions\when('did_action')->justReturn(0);
    Filters\expectAdded('block_type_metadata')->once();

    $plugin = Plugin::boot('/plugins/hexablock/hexablock.php');
    Plugin::boot('/plugins/hexablock/hexablock.php');

    expect($plugin->engine()->isMergingMetadata())->toBeTrue()
        ->and($plugin->engine()->isListening())->toBeFalse();
});

it('is not running before it boots', function (): void {
    expect(Plugin::instance())->toBeNull();
});

it('starts the core, then registers the editor script, then the blocks', function (): void {
    $plugin = new TemporaryDirectory;
    $plugin->write('build/editor/manifest.json', json_encode(['resources/js/editor.js' => ['file' => 'assets/editor-1.js']], JSON_THROW_ON_ERROR));
    $plugin->write('build/editor/assets/editor-1.js', '(function(){})();');
    $plugin->write('resources/views/blocks/card/block.json', '{"name": "hexablock/card", "editorScript": "hexablock-editor"}');

    $calls = [];
    $initRan = 0;
    Functions\when('did_action')->alias(function () use (&$initRan): int {
        return $initRan;
    });
    Functions\when('wp_add_inline_script')->justReturn(true);
    Functions\when('wp_script_is')->justReturn(false);
    Functions\when('wp_register_script')->alias(function (string $handle) use (&$calls): bool {
        $calls[] = 'script:'.$handle;

        return true;
    });
    Functions\when('plugins_url')->alias(fn (string $path): string => 'https://example.com/hexablock/'.$path);
    Functions\when('register_block_type')->alias(function (string $directory) use (&$calls): bool {
        $calls[] = 'block:'.basename($directory);

        return true;
    });

    $instance = Plugin::boot($plugin->path.'/hexablock.php');
    expect($calls)->toBe([]);

    // init runs: the plugin's callback, then the core's runtime registers its own handle at once (init has run).
    $initRan = 1;
    $instance->start();

    expect($instance->engine()->isListening())->toBeTrue()
        ->and($calls)->toBe(['script:hexablock-block-editor', 'script:hexablock-editor', 'block:card']);

    $plugin->remove();
});

it('starts at once when it boots after init, as a late loader would boot it', function (): void {
    $plugin = new TemporaryDirectory;
    $started = [];
    Functions\when('did_action')->alias(fn (string $hook): int => $hook === 'init' ? 1 : 0);
    Functions\when('wp_script_is')->justReturn(false);
    Functions\when('wp_add_inline_script')->justReturn(true);
    Functions\when('wp_register_script')->alias(function (string $handle) use (&$started): bool {
        $started[] = $handle;

        return true;
    });
    Actions\expectAdded('init')->never();
    Actions\expectAdded('admin_notices')->once(); // no build in this folder

    $instance = Plugin::boot($plugin->path.'/hexablock.php');

    expect($instance->engine()->isListening())->toBeTrue()
        ->and($started)->toBe(['hexablock-block-editor']);

    // Booting again changes nothing.
    Plugin::boot($plugin->path.'/hexablock.php');
    expect($started)->toBe(['hexablock-block-editor']);

    $plugin->remove();
});

it('waits for init when it boots before', function (): void {
    Functions\when('did_action')->justReturn(0);
    Actions\expectAdded('init')->once();

    expect(Plugin::boot('/plugins/hexablock/hexablock.php')->engine()->isListening())->toBeFalse();
});
