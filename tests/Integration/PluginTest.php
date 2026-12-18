<?php

declare(strict_types=1);

use Pollora\HexaBlock\Core\Infrastructure\Editor\BlockEditor;
use Pollora\HexaBlock\Core\Infrastructure\Editor\RestBlockPreview;
use Pollora\HexaBlock\Core\Infrastructure\WordPress\BlockMetadataHooks;
use Pollora\HexaBlock\Plugin\Plugin;

it('is active and started by WordPress itself, without an error', function (): void {
    expect(is_plugin_active(HEXABLOCK_PLUGIN))->toBeTrue()
        ->and(Plugin::instance())->toBeInstanceOf(Plugin::class)
        ->and(realpath(Plugin::instance()->file()))->toBe(realpath(hexablockPluginFile()))
        ->and(Plugin::instance()->engine()->isListening())->toBeTrue()
        ->and(Plugin::instance()->engine()->isMergingMetadata())->toBeTrue()
        ->and(class_exists(BlockEditor::class))->toBeTrue();

    $errors = array_values(array_filter($GLOBALS['hexablock_boot_errors'], static function (string $error): bool {
        preg_match('/ in (.+):\d+$/', $error, $match);

        return isHexablockFile($match[1] ?? '');
    }));

    expect($errors)->toBe([]);
});

it('is installed the way the environment says', function (): void {
    $pluginDirectory = dirname(hexablockPluginFile());
    $pluginClass = (string) (new ReflectionClass(Plugin::class))->getFileName();
    $coreClass = (string) (new ReflectionClass(BlockEditor::class))->getFileName();

    match (hexablockLayout()) {
        'directory' => expect(is_link($pluginDirectory))->toBeFalse()
            ->and(is_file($pluginDirectory.'/vendor/autoload.php'))->toBeTrue(),
        'symlink' => expect(is_link($pluginDirectory))->toBeTrue()
            ->and(is_file($pluginDirectory.'/vendor/autoload.php'))->toBeTrue(),
        // Composer put the plugin in web/app/plugins/ and its dependencies in the site's vendor/: the plugin has none.
        'bedrock' => expect(is_link($pluginDirectory))->toBeFalse()
            ->and(file_exists($pluginDirectory.'/vendor'))->toBeFalse()
            ->and(str_starts_with(WP_CONTENT_DIR, dirname(ABSPATH)))->toBeTrue()
            ->and(realpath($pluginClass))->toStartWith(realpath($pluginDirectory).'/src/')
            ->and(realpath($coreClass))->toStartWith(realpath(dirname(ABSPATH, 2)).'/vendor/pollora/hexablock-core/'),
    };
});

it('starts on init, once', function (): void {
    expect(callbacksOf('init', Plugin::class, 'start'))->toHaveCount(1)
        ->and(has_action('init', [Plugin::instance(), 'start']))->toBe(Plugin::PRIORITY)
        ->and(callbacksOf('rest_request_before_callbacks', RestBlockPreview::class))->toHaveCount(1)
        ->and(wp_script_is('hexablock-block-editor', 'registered'))->toBeTrue();
});

it('changes nothing when its main file is included again', function (): void {
    $before = Plugin::instance();

    $watched = watchErrors(static fn (): mixed => require hexablockPluginFile());

    expect($watched['errors'])->toBe([])
        ->and($watched['output'])->toBe('')
        ->and(Plugin::instance())->toBe($before)
        ->and(callbacksOf('init', Plugin::class, 'start'))->toHaveCount(1)
        ->and(callbacksOf('rest_request_before_callbacks', RestBlockPreview::class))->toHaveCount(1)
        ->and(callbacksOf('block_type_metadata', BlockMetadataHooks::class))->toHaveCount(1);
});

it('activates without output, error or notice', function (): void {
    logInAdministrator();
    deactivate_plugins(HEXABLOCK_PLUGIN, true);
    expect(is_plugin_active(HEXABLOCK_PLUGIN))->toBeFalse();

    // activate_plugin() includes the main file again, as WordPress does when a user activates the plugin, and refuses
    // a plugin that prints anything.
    $watched = watchErrors(static fn (): mixed => activate_plugin(HEXABLOCK_PLUGIN));

    expect($watched['result'])->toBeNull()
        ->and($watched['errors'])->toBe([])
        ->and($watched['output'])->toBe('')
        ->and(is_plugin_active(HEXABLOCK_PLUGIN))->toBeTrue()
        ->and(callbacksOf('init', Plugin::class, 'start'))->toHaveCount(1);
});

it('reports what WP_DEBUG is set to', function (): void {
    // Not a check: the run's output says which mode the suite ran in, since the suite runs with and without it.
    fwrite(STDERR, sprintf("\n[hexablock] WordPress %s, PHP %s, WP_DEBUG %s, layout %s\n", get_bloginfo('version'), PHP_VERSION, WP_DEBUG ? 'on' : 'off', hexablockLayout()));
    expect(defined('WP_DEBUG'))->toBeTrue();
});
