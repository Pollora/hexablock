<?php

declare(strict_types=1);

/*
 * The active theme is tests/Fixtures/theme (hexablock-test-theme): it overrides blocks of the plugin with files of its
 * own, in hexablock/{block}/, and calls nothing of the plugin or of hexablock-core. What it changes comes from what the
 * plugin starts by itself.
 */

// The editor's own functions (the settings it receives), which a front request does not load.
require_once ABSPATH.'wp-admin/includes/admin.php';

beforeEach(function (): void {
    expect(get_stylesheet())->toBe(HEXABLOCK_TEST_THEME, 'The integration suite runs with the theme of tests/Fixtures/theme active: see README.md, Development.');
});

afterEach(function (): void {
    wp_set_current_user(0);
});

afterAll(function (): void {
    require_once ABSPATH.'wp-admin/includes/user.php';

    if ($id = username_exists('hexablock-editor')) {
        wp_delete_user((int) $id);
    }
});

/** A block of the plugin with no attribute given, as an editor inserts it. */
function renderWithDefaults(string $name): string
{
    return render_block(['blockName' => $name, 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);
}

it('merges a partial block.json of the theme into a block of the plugin: a keyword and a default value', function (): void {
    $block = WP_Block_Type_Registry::get_instance()->get_registered('hexablock/test-card');

    expect($block)->not->toBeNull()
        ->and($block->keywords)->toBe(['theme-kw'])
        ->and($block->attributes['title'])->toBe(['type' => 'string', 'default' => 'FromTheme'])
        ->and($block->title)->toBe('HexaBlock test card');

    // What the editor receives for its inserter and its blocks.
    $settings = get_block_editor_server_block_settings()['hexablock/test-card'];

    expect($settings['keywords'])->toBe(['theme-kw'])
        ->and($settings['attributes']['title']['default'])->toBe('FromTheme');
});

it('renders the default value of the theme on the page and in the editor preview', function (): void {
    logInEditor();

    $preview = previewBlock('hexablock/test-card');

    expect(renderWithDefaults('hexablock/test-card'))->toContain('<h2 class="test-card__title">FromTheme</h2>')
        ->and($preview->get_status())->toBe(200)
        ->and($preview->get_data()['rendered'])->toContain('<h2 class="test-card__title">FromTheme</h2>');
});

it('renders the view of the theme instead of the block\'s, on the page and in the editor preview', function (): void {
    logInEditor();
    expect(current_user_can('manage_options'))->toBeFalse()
        ->and(current_user_can('edit_posts'))->toBeTrue();

    $page = renderWithDefaults('hexablock/test-card-styled');
    $preview = previewBlock('hexablock/test-card-styled');

    expect($page)->toContain('styled by the test theme')
        ->toMatch('/<div class="[^"]*\btest-card-styled--theme\b[^"]*\bwp-block-hexablock-test-card-styled\b[^"]*">/')
        ->not->toContain('>styled</div>')
        ->and($preview->get_status())->toBe(200)
        ->and(trim($preview->get_data()['rendered']))->toBe(trim($page));
});

it('lets the theme swap a view with the pollora/hexablock/view filter, added at any time before rendering', function (): void {
    $folder = sys_get_temp_dir().'/hexablock-view-'.bin2hex(random_bytes(6));
    mkdir($folder);
    file_put_contents($folder.'/render.php', '<?php defined(\'ABSPATH\') || exit; ?><p class="filtered-view">from the filter</p>');
    $filter = static fn (?string $path, string $block): ?string => $block === 'hexablock/test-card-styled' ? $folder.'/render.php' : $path;
    add_filter('pollora/hexablock/view', $filter, 10, 2);

    try {
        $page = renderWithDefaults('hexablock/test-card-styled');
    } finally {
        remove_filter('pollora/hexablock/view', $filter, 10);
        unlink($folder.'/render.php');
        rmdir($folder);
    }

    expect($page)->toContain('<p class="filtered-view">from the filter</p>')
        ->and(renderWithDefaults('hexablock/test-card-styled'))->toContain('styled by the test theme');
});
