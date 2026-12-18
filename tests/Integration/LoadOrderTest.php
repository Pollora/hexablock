<?php

declare(strict_types=1);

use Pollora\HexaBlock\Core\Infrastructure\Editor\RenderCallback;

/*
 * What a running WordPress cannot do twice, each in a WordPress process of its own (runWordPressProcess()): the
 * plugin's main file loaded after init, and a block name another plugin registered first.
 */

it('registers its blocks with the theme\'s overrides when its main file is loaded after init', function (): void {
    $result = runWordPressProcess('late');

    expect($result['pluginActive'])->toBeFalse()
        ->and($result['pluginLoadedBeforeMainFile'])->toBeFalse()
        ->and($result['initRan'])->toBeGreaterThan(0)
        ->and($result['theme'])->toBe(HEXABLOCK_TEST_THEME)
        ->and($result['listening'])->toBeTrue()
        ->and($result['card']['keywords'])->toBe(['theme-kw'])
        ->and($result['card']['titleDefault'])->toBe('FromTheme')
        ->and($result['card']['renderCallback'])->toBe(RenderCallback::class)
        ->and($result['card']['page'])->toContain('<h2 class="test-card__title">FromTheme</h2>')
        ->and($result['styled']['page'])->toContain('styled by the test theme')
        ->and($result['errors'])->toBe([])
        ->and($result['doingItWrong'])->toBe([]);
});

it('leaves a block name another plugin registered first to that plugin, without a warning', function (): void {
    $result = runWordPressProcess('taken');

    expect($result['pluginActive'])->toBeTrue()
        ->and($result['listening'])->toBeTrue()
        ->and($result['card']['renderCallback'])->toBe('Closure')
        ->and($result['card']['page'])->toBe('<p class="other-plugin-card">rendered by another plugin</p>')
        ->and($result['styled']['renderCallback'])->toBe(RenderCallback::class)
        ->and($result['styled']['page'])->toContain('styled by the test theme')
        ->and($result['errors'])->toBe([])
        ->and($result['doingItWrong'])->toBe([]);
});
