<?php

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Pollora\HexaBlock\Plugin\EditorScript;
use Pollora\HexaBlock\Plugin\Tests\Unit\Support\TemporaryDirectory;

beforeEach(function (): void {
    $this->build = new TemporaryDirectory;
    $this->scripts = [];

    Functions\when('wp_script_is')->justReturn(false);
    Functions\when('plugins_url')->alias(fn (string $path, string $file): string => 'https://example.com/wp-content/plugins/'.basename(dirname($file)).'/'.$path);
    Functions\when('wp_register_script')->alias(function (string $handle, string $src, array $deps, mixed $version, bool $inFooter): bool {
        $this->scripts[] = compact('handle', 'src', 'deps', 'version', 'inFooter');

        return true;
    });
});

afterEach(function (): void {
    $this->build->remove();
});

/** Writes the manifest, and the file of each entry that names one unless told not to. */
function manifest(TemporaryDirectory $build, array $manifest, bool $withFiles = true): void
{
    $build->write('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));

    foreach ($manifest as $key => $entry) {
        if ($withFiles && $key === 'resources/js/editor.js' && is_string($entry['file'] ?? null) && $entry['file'] !== '') {
            $build->write($entry['file'], '(function(){})();');
        }
    }
}

it('registers the bundle the manifest names, with the core runtime and the WordPress scripts of the build as dependencies', function (): void {
    manifest($this->build, [
        'resources/js/editor.js' => ['file' => 'assets/editor-Ab12.js', 'isEntry' => true],
        'editor.deps.json' => ['file' => 'assets/editor.deps-Cd34.json'],
    ]);
    $this->build->write('assets/editor.deps-Cd34.json', '["wp-blocks", "wp-element"]');
    $this->build->write('assets/editor-Ab12.js', '(function(){})();');

    $registered = (new EditorScript('/srv/wp-content/plugins/hexablock/hexablock.php', $this->build->path))->register();

    expect($registered)->toBeTrue()
        ->and($this->scripts)->toBe([[
            'handle' => 'hexablock-editor',
            'src' => 'https://example.com/wp-content/plugins/hexablock/build/editor/assets/editor-Ab12.js',
            'deps' => ['hexablock-block-editor', 'wp-blocks', 'wp-element'],
            'version' => null,
            'inFooter' => true,
        ]]);
});

it('depends on the core runtime alone when the build imports no WordPress script', function (array $manifest, ?string $dependencies): void {
    manifest($this->build, $manifest);

    if ($dependencies !== null) {
        $this->build->write('assets/editor.deps.json', $dependencies);
    }

    (new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register();

    expect($this->scripts[0]['deps'])->toBe(['hexablock-block-editor']);
})->with([
    'no dependency file' => [['resources/js/editor.js' => ['file' => 'assets/editor.js']], null],
    'listed but missing' => [['resources/js/editor.js' => ['file' => 'assets/editor.js'], 'editor.deps.json' => ['file' => 'assets/gone.json']], null],
    'invalid JSON' => [['resources/js/editor.js' => ['file' => 'assets/editor.js'], 'editor.deps.json' => ['file' => 'assets/editor.deps.json']], '["wp-blocks"'],
    'not a list of names' => [['resources/js/editor.js' => ['file' => 'assets/editor.js'], 'editor.deps.json' => ['file' => 'assets/editor.deps.json']], '[1, "", null, ["wp-blocks"]]'],
    'entry without a file' => [['resources/js/editor.js' => ['file' => 'assets/editor.js'], 'editor.deps.json' => ['src' => 'editor.deps.json']], null],
]);

it('lists each dependency once', function (): void {
    manifest($this->build, [
        'resources/js/editor.js' => ['file' => 'assets/editor.js'],
        'editor.deps.json' => ['file' => 'assets/editor.deps.json'],
    ]);
    $this->build->write('assets/editor.deps.json', '["wp-blocks", "wp-blocks", "wp-element"]');

    (new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register();

    expect($this->scripts[0]['deps'])->toBe(['hexablock-block-editor', 'wp-blocks', 'wp-element']);
});

it('registers nothing without a build, and tells the administrators', function (?string $manifest): void {
    if ($manifest !== null) {
        $this->build->write('manifest.json', $manifest);
    }

    Actions\expectAdded('admin_notices')->once();

    $registered = (new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register();

    expect($registered)->toBeFalse()
        ->and($this->scripts)->toBe([]);
})->with([
    'no manifest' => null,
    'invalid manifest' => '{"resources/js/editor.js": ',
    'no editor entry' => '{"resources/views/blocks/card/style.css": {"file": "assets/style.css"}}',
    'entry without a file' => '{"resources/js/editor.js": {"src": "resources/js/editor.js"}}',
    'empty file name' => '{"resources/js/editor.js": {"file": ""}}',
]);

it('registers nothing when the manifest names a file the build does not hold, and tells the administrators', function (): void {
    // A partial deployment: the manifest is there, the bundle it names is not.
    manifest($this->build, ['resources/js/editor.js' => ['file' => 'assets/editor-Ab12.js']], withFiles: false);

    Actions\expectAdded('admin_notices')->once();

    expect((new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register())->toBeFalse()
        ->and($this->scripts)->toBe([]);
});

it('refuses a manifest entry that points outside the build', function (): void {
    $this->build->write('../outside.js', '');
    $this->build->write('manifest.json', '{"resources/js/editor.js": {"file": "../outside.js"}}');

    Actions\expectAdded('admin_notices')->once();

    expect((new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register())->toBeFalse();
});

it('keeps a handle registered before it', function (): void {
    Functions\when('wp_script_is')->alias(fn (string $handle, string $status): bool => $handle === 'hexablock-editor' && $status === 'registered');
    Actions\expectAdded('admin_notices')->never();

    expect((new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->register())->toBeTrue()
        ->and($this->scripts)->toBe([]);
});

it('shows the missing build notice to users who may activate plugins only', function (bool $canActivate): void {
    Functions\when('current_user_can')->alias(fn (string $capability): bool => $capability === 'activate_plugins' && $canActivate);
    Functions\when('esc_html__')->alias(fn (string $text): string => htmlspecialchars($text, ENT_QUOTES));

    ob_start();
    (new EditorScript('/plugins/hexablock/hexablock.php', $this->build->path))->missingBuildNotice();
    $output = (string) ob_get_clean();

    if ($canActivate) {
        expect($output)->toContain('class="notice notice-warning"')->toContain('npm ci &amp;&amp; npm run build');
    } else {
        expect($output)->toBe('');
    }
})->with([
    'administrator' => [true],
    'editor' => [false],
]);
