<?php

declare(strict_types=1);

use Pollora\HexaBlock\Plugin\Blocks;
use Pollora\HexaBlock\Plugin\EditorScript;
use Pollora\HexaBlock\Plugin\Plugin;

/*
 * What the plugin refuses, on a real WordPress: the warnings are WordPress's own wp_trigger_error(), shown with WP_DEBUG
 * only, and the notice is printed by WordPress's admin_notices.
 */

/** A folder of its own under the system's temporary folder, removed after the test. */
function scratchFolder(): string
{
    $folder = sys_get_temp_dir().'/hexablock-integration-'.bin2hex(random_bytes(6));
    mkdir($folder, 0777, true);

    return $folder;
}

function removeFolder(string $folder): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }

    rmdir($folder);
}

/**
 * @return list<string> the warnings raised while the callback runs, wherever they come from
 */
function warningsOf(callable $callback): array
{
    $warnings = [];
    set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    }, E_USER_WARNING);

    try {
        $callback();
    } finally {
        restore_error_handler();
    }

    return $warnings;
}

it('refuses a block with an index.js, or with an editor script of its own, with a warning in debug mode only', function (): void {
    $blocks = scratchFolder();
    mkdir($blocks.'/index-block');
    file_put_contents($blocks.'/index-block/block.json', '{"name": "hexablock-refused/index-block", "editorScript": "hexablock-editor"}');
    file_put_contents($blocks.'/index-block/index.js', '');
    mkdir($blocks.'/file-block');
    file_put_contents($blocks.'/file-block/block.json', '{"name": "hexablock-refused/file-block", "editorScript": "file:./index.js"}');

    try {
        $warnings = warningsOf(fn () => (new Blocks($blocks, Plugin::instance()->engine()))->register());
    } finally {
        removeFolder($blocks);
    }

    $registry = WP_Block_Type_Registry::get_instance();
    expect($registry->is_registered('hexablock-refused/index-block'))->toBeFalse()
        ->and($registry->is_registered('hexablock-refused/file-block'))->toBeFalse();

    if (WP_DEBUG) {
        expect($warnings)->toHaveCount(2)
            ->and($warnings[0])->toContain('register_block_type(): HexaBlock:')->toContain('file-block/block.json must name "hexablock-editor"')
            ->and($warnings[1])->toContain('index-block/index.js is an editor script of its own');
    } else {
        expect($warnings)->toBe([]);
    }
});

it('registers no editor script when the manifest names a file the build does not hold, and tells the administrators', function (): void {
    $build = scratchFolder();
    file_put_contents($build.'/manifest.json', '{"resources/js/editor.js": {"file": "assets/editor-gone.js", "isEntry": true}}');
    $registered = wp_scripts()->registered[EditorScript::HANDLE];
    wp_deregister_script(EditorScript::HANDLE);
    $script = new EditorScript(hexablockPluginFile(), $build);

    try {
        $result = $script->register();
        $handle = wp_script_is(EditorScript::HANDLE, 'registered');
        logInAdministrator();
        ob_start();
        do_action('admin_notices');
        $notices = (string) ob_get_clean();
    } finally {
        remove_action('admin_notices', [$script, 'missingBuildNotice']);
        wp_set_current_user(0);
        wp_scripts()->registered[EditorScript::HANDLE] = $registered;
        removeFolder($build);
    }

    expect($result)->toBeFalse()
        ->and($handle)->toBeFalse()
        ->and($notices)->toContain('HexaBlock: the editor script is not built');
});
