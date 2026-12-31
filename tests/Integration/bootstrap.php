<?php

declare(strict_types=1);

/**
 * Bootstrap of the integration suite: loads a real WordPress where the plugin is installed and active, as a site has
 * it. Nothing of the plugin is loaded here: WordPress loads it, from its plugins folder.
 *
 *     WP_PATH=/path/to/wordpress HEXABLOCK_LAYOUT=symlink composer test:integration
 *
 * - WP_PATH: the directory that holds wp-load.php.
 * - HEXABLOCK_LAYOUT: how the plugin is installed, which the tests check: `directory` (a folder of the plugins folder,
 *   with its own vendor/), `symlink` (a symbolic link in the plugins folder, with its own vendor/) or `bedrock` (installed
 *   by Composer into web/app/plugins/, its dependencies in the site's vendor/).
 *
 * tests/bin/fixture-plugin.sh builds the plugin with the test blocks, tests/bin/bedrock-site.sh a Bedrock site; the
 * WordPress matrix workflow (.github/workflows/wordpress.yml) shows the whole setup.
 *
 * Run the suite with `pest --test-directory=tests/Integration -c phpunit.integration.xml` (the `test:integration` script
 * of composer.json), so that Pest does not load tests/Pest.php, where the unit suite sets Brain Monkey up.
 */
$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';

if (! is_file($autoload)) {
    fwrite(STDERR, "Composer's autoloader is missing: run composer install.\n");
    exit(1);
}

require_once $autoload;

$wordpressPath = getenv('WP_PATH') ?: (getenv('WP_CORE_DIR') ?: '');

if ($wordpressPath === '' || ! is_file($wordpressPath.'/wp-load.php')) {
    fwrite(STDERR, "WordPress not found: set WP_PATH to the directory that holds wp-load.php (got \"{$wordpressPath}\").\n");
    exit(1);
}

if (! in_array(getenv('HEXABLOCK_LAYOUT'), ['directory', 'symlink', 'bedrock'], true)) {
    fwrite(STDERR, "Set HEXABLOCK_LAYOUT to how the plugin is installed: directory, symlink or bedrock.\n");
    exit(1);
}

// No theme output, no cron request. Every define is guarded: wp-config.php may define the same constants.
defined('WP_USE_THEMES') || define('WP_USE_THEMES', false);
defined('DISABLE_WP_CRON') || define('DISABLE_WP_CRON', true);

// The errors WordPress and the plugin raise while they load, which the suite checks there are none of.
$GLOBALS['hexablock_boot_errors'] = [];
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    $GLOBALS['hexablock_boot_errors'][] = sprintf('%d: %s in %s:%d', $level, $message, $file, $line);

    return false;
});

require_once $wordpressPath.'/wp-load.php';

restore_error_handler();
unset($autoload, $wordpressPath);
