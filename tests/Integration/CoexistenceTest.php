<?php

declare(strict_types=1);

use Pollora\HexaBlock\Core\Infrastructure\Editor\BlockEditor;
use Pollora\HexaBlock\Core\Infrastructure\Editor\RestBlockPreview;

/*
 * Another plugin of the site embeds hexablock-core too and starts it with the same entry point. With the same classes
 * (an unprefixed copy), both engines listen; the editor runtime is registered once, and the plugin's blocks render
 * once, on the page and in the preview. Electing a single engine among several copies is the core's job
 * (Pollora/hexablock-core#43).
 */
beforeEach(function (): void {
    $this->hooks = ['rest_request_before_callbacks', 'rest_request_after_callbacks', 'render_block_context'];
    $this->before = array_map(static fn (string $hook): int => count(callbacksOf($hook, RestBlockPreview::class)), $this->hooks);
});

afterEach(function (): void {
    // Removes the other engine's callbacks: the next tests see the site as WordPress started it.
    foreach ($this->hooks as $index => $hook) {
        foreach (array_slice(callbacksOf($hook, RestBlockPreview::class), $this->before[$index]) as $callback) {
            remove_filter($hook, $callback, 10);
        }
    }
});

it('keeps one editor runtime and renders each block once when another plugin starts the core too', function (): void {
    logInAdministrator();
    $inline = wp_scripts()->get_data('hexablock-block-editor', 'after');

    $watched = watchErrors(static fn (): BlockEditor => (new BlockEditor)->listen());

    $preview = previewBlock('hexablock/test-card', ['title' => 'Twice']);
    $page = render_block(['blockName' => 'hexablock/test-card', 'attrs' => ['title' => 'Twice'], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);

    expect($watched['errors'])->toBe([])
        ->and(callbacksOf('rest_request_before_callbacks', RestBlockPreview::class))->toHaveCount(2)
        ->and(wp_scripts()->get_data('hexablock-block-editor', 'after'))->toBe($inline)
        ->and($preview->get_status())->toBe(200)
        ->and(substr_count($preview->get_data()['rendered'], 'test-card__title'))->toBe(1)
        ->and(substr_count($page, 'test-card__title'))->toBe(1);
});
