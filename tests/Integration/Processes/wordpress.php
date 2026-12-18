<?php

declare(strict_types=1);

/*
 * A WordPress loaded in a PHP process of its own by runWordPressProcess() (tests/Integration/Pest.php), with the
 * installation the suite runs against (WP_PATH, WP_DEBUG). It prints what WordPress registered, as JSON, on a line
 * that starts with HEXABLOCK_RESULT:. Nothing of the repository is loaded: WordPress and the plugin load their own
 * classes, as on a site.
 *
 *     php wordpress.php late    the plugin is not among the active plugins; its main file is included once WordPress
 *                               has loaded, after init (a late loader)
 *     php wordpress.php taken   another plugin registers hexablock/test-card on init, before the plugin
 */

use Pollora\HexaBlock\Plugin\Plugin;

$scenario = $argv[1] ?? '';

if (! in_array($scenario, ['late', 'taken'], true)) {
    fwrite(STDERR, "Usage: php wordpress.php late|taken\n");
    exit(2);
}

$wordpress = getenv('WP_PATH') ?: '';

if ($wordpress === '' || ! is_file($wordpress.'/wp-load.php')) {
    fwrite(STDERR, "Set WP_PATH to the directory that holds wp-load.php.\n");
    exit(2);
}

const HEXABLOCK_MAIN_FILE = 'hexablock/hexablock.php';
const OTHER_PLUGIN_OUTPUT = '<p class="other-plugin-card">rendered by another plugin</p>';

/** @var list<array{message: string, file: string, line: int, level: int}> $raised every PHP error raised meanwhile */
$raised = [];
/** @var list<string> $doingItWrong the functions WordPress said were used incorrectly */
$doingItWrong = [];

set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$raised): bool {
    $raised[] = ['message' => $message, 'file' => $file, 'line' => $line, 'level' => $level];

    return false;
});

// Hooks set before WordPress loads (WordPress turns them into real hooks as it starts), as a plugin loaded first would.
$GLOBALS['wp_filter'] = [
    'doing_it_wrong_run' => [10 => [[
        'function' => static function (string $function) use (&$doingItWrong): void {
            $doingItWrong[] = $function;
        },
        'accepted_args' => 1,
    ]]],
];

if ($scenario === 'late') {
    $GLOBALS['wp_filter']['option_active_plugins'] = [10 => [[
        'function' => static fn (mixed $plugins): mixed => is_array($plugins) ? array_values(array_diff($plugins, [HEXABLOCK_MAIN_FILE])) : $plugins,
        'accepted_args' => 1,
    ]]];
} else {
    // Another plugin, loaded before HexaBlock, registers a block of the same name on init, at the default priority.
    $GLOBALS['wp_filter']['init'] = [10 => [[
        'function' => static function (): void {
            register_block_type('hexablock/test-card', ['render_callback' => static fn (): string => OTHER_PLUGIN_OUTPUT]);
        },
        'accepted_args' => 0,
    ]]];
}

define('WP_USE_THEMES', false);
define('DISABLE_WP_CRON', true);

require $wordpress.'/wp-load.php';

$loadedBefore = class_exists(Plugin::class, false);

if ($scenario === 'late') {
    require WP_PLUGIN_DIR.'/'.HEXABLOCK_MAIN_FILE;
}

$registry = WP_Block_Type_Registry::get_instance();
$card = $registry->get_registered('hexablock/test-card');
$styled = $registry->get_registered('hexablock/test-card-styled');
$render = static fn (string $name): string => render_block(['blockName' => $name, 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);

restore_error_handler();

// The errors of the plugin or of hexablock-core: raised in their files, or naming HexaBlock (wp_trigger_error() raises
// the plugin's warnings from a file of WordPress).
$own = array_filter([
    realpath(WP_PLUGIN_DIR.'/hexablock') ?: null,
    class_exists(Plugin::class) ? realpath(dirname((string) (new ReflectionClass(Plugin::class))->getFileName(), 2)) ?: null : null,
]);
$errors = [];

foreach ($raised as $error) {
    $file = realpath($error['file']) ?: $error['file'];
    $isOwn = stripos($error['message'], 'hexablock') !== false || str_contains($file, '/pollora/hexablock-core/');

    foreach ($own as $directory) {
        $isOwn = $isOwn || str_starts_with($file, $directory.'/');
    }

    if ($isOwn) {
        $errors[] = sprintf('%d: %s in %s:%d', $error['level'], $error['message'], $error['file'], $error['line']);
    }
}

echo "\nHEXABLOCK_RESULT:".json_encode([
    'initRan' => did_action('init'),
    'pluginLoadedBeforeMainFile' => $loadedBefore,
    'pluginActive' => in_array(HEXABLOCK_MAIN_FILE, (array) get_option('active_plugins'), true),
    'listening' => Plugin::instance()?->engine()->isListening(),
    'theme' => get_stylesheet(),
    'card' => $card === null ? null : [
        'keywords' => $card->keywords,
        'titleDefault' => $card->attributes['title']['default'] ?? null,
        'renderCallback' => is_object($card->render_callback) ? get_class($card->render_callback) : gettype($card->render_callback),
        'page' => $render('hexablock/test-card'),
    ],
    'styled' => $styled === null ? null : [
        'renderCallback' => is_object($styled->render_callback) ? get_class($styled->render_callback) : gettype($styled->render_callback),
        'page' => $render('hexablock/test-card-styled'),
    ],
    'errors' => $errors,
    'doingItWrong' => $doingItWrong,
], JSON_THROW_ON_ERROR)."\n";
