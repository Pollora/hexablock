<?php

declare(strict_types=1);

use Pollora\HexaBlock\Core\Infrastructure\Editor\RenderCallback;
use Pollora\HexaBlock\Plugin\EditorScript;

// The editor's own functions (the settings it receives, its screen), which a front request does not load.
require_once ABSPATH.'wp-admin/includes/admin.php';

const TEST_BLOCKS = ['hexablock/test-card', 'hexablock/test-card-styled'];

/** The build the plugin loads, read from its own folder. */
function builtEditorScript(): string
{
    $manifest = json_decode((string) file_get_contents(dirname(hexablockPluginFile()).'/build/editor/manifest.json'), true);

    return $manifest[EditorScript::ENTRY]['file'];
}

it('registers the shared editor script from the build of the installed plugin', function (): void {
    $script = wp_scripts()->registered[EditorScript::HANDLE] ?? null;

    expect($script)->not->toBeNull()
        ->and($script->src)->toBe(content_url('plugins/hexablock/build/editor/'.builtEditorScript()))
        ->and(is_file(dirname(hexablockPluginFile()).'/build/editor/'.builtEditorScript()))->toBeTrue()
        ->and($script->deps)->toBe(['hexablock-block-editor', 'wp-blocks', 'wp-element']);
});

it('registers each test block, edited through the shared script and rendered by the core', function (): void {
    $registry = WP_Block_Type_Registry::get_instance();

    foreach (TEST_BLOCKS as $name) {
        $block = $registry->get_registered($name);

        expect($block)->not->toBeNull()
            ->and($block->editor_script_handles)->toBe([EditorScript::HANDLE])
            ->and($block->render_callback)->toBeInstanceOf(RenderCallback::class);
    }

    // What the editor receives to list the blocks in its inserter.
    expect(array_keys(get_block_editor_server_block_settings()))->toContain(...TEST_BLOCKS);
});

it('loads the shared script once in the editor, after the core runtime and the WordPress scripts it uses', function (): void {
    logInAdministrator();
    set_current_screen('post');
    get_current_screen()->is_block_editor(true);

    $watched = watchErrors(static function (): string {
        do_action('enqueue_block_editor_assets');
        ob_start();
        wp_scripts()->do_items(false);

        return (string) ob_get_clean();
    });
    $html = $watched['result'];
    $src = content_url('plugins/hexablock/build/editor/'.builtEditorScript());

    expect($watched['errors'])->toBe([])
        ->and(substr_count($html, $src))->toBe(1)
        ->and(strpos($html, 'id="hexablock-block-editor-js-after"'))->toBeLessThan(strpos($html, $src))
        ->and(strpos($html, 'wp-includes/js/dist/blocks'))->toBeLessThan(strpos($html, $src))
        ->and(strpos($html, 'wp-includes/js/dist/element'))->toBeLessThan(strpos($html, $src));
});

it('renders a test block on the page and in the editor preview with the same view', function (): void {
    logInAdministrator();

    $page = render_block([
        'blockName' => 'hexablock/test-card',
        'attrs' => ['title' => 'Hello'],
        'innerBlocks' => [],
        'innerHTML' => '',
        'innerContent' => [],
    ]);
    $preview = previewBlock('hexablock/test-card', ['title' => 'Hello']);

    expect($page)->toContain('<h2 class="test-card__title">Hello</h2>')
        ->toMatch('/<section class="[^"]*\\bwp-block-hexablock-test-card\\b[^"]*">/')
        ->and($preview)->toBeInstanceOf(WP_REST_Response::class)
        ->and($preview->get_status())->toBe(200)
        ->and($preview->get_data()['rendered'])->toContain('<h2 class="test-card__title">Hello</h2>');
});
