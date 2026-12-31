<?php

declare(strict_types=1);

use Pollora\HexaBlock\Core\Infrastructure\Editor\RestBlockPreview;

/*
 * Helpers of the integration suite, loaded by Pest because the suite runs with --test-directory=tests/Integration. A
 * real WordPress is loaded (tests/Integration/bootstrap.php): no double of WordPress here.
 */

/** The plugin's main file, as WordPress names it. */
const HEXABLOCK_PLUGIN = 'hexablock/hexablock.php';

/** How the plugin is installed: directory, symlink or bedrock. */
function hexablockLayout(): string
{
    return (string) getenv('HEXABLOCK_LAYOUT');
}

/** The plugin's main file, in the plugins folder. */
function hexablockPluginFile(): string
{
    return WP_PLUGIN_DIR.'/'.HEXABLOCK_PLUGIN;
}

/** Whether a file belongs to the plugin or to hexablock-core, wherever they are installed. */
function isHexablockFile(string $file): bool
{
    $real = realpath($file) ?: $file;
    $plugin = realpath(dirname(hexablockPluginFile())) ?: dirname(hexablockPluginFile());

    return str_starts_with($real, $plugin.'/') || str_contains($real, '/pollora/hexablock-core/');
}

/**
 * Runs a callback and returns the PHP errors raised by the plugin or the core meanwhile, with the callback's output.
 *
 * @return array{errors: list<string>, output: string, result: mixed}
 */
function watchErrors(callable $callback): array
{
    $errors = [];
    set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$errors): bool {
        if (isHexablockFile($file)) {
            $errors[] = sprintf('%d: %s in %s:%d', $level, $message, $file, $line);
        }

        return false;
    });
    ob_start();

    try {
        $result = $callback();
    } finally {
        $output = (string) ob_get_clean();
        restore_error_handler();
    }

    return ['errors' => $errors, 'output' => $output, 'result' => $result];
}

/**
 * The callbacks of a hook whose function is a method of the given class.
 *
 * @param  class-string  $class
 * @return list<array{object, string}>
 */
function callbacksOf(string $hook, string $class, ?string $method = null): array
{
    $found = [];

    foreach ($GLOBALS['wp_filter'][$hook]->callbacks ?? [] as $callbacks) {
        foreach ($callbacks as $callback) {
            $function = $callback['function'];

            if (is_array($function) && $function[0] instanceof $class && ($method === null || $function[1] === $method)) {
                $found[] = $function;
            }
        }
    }

    return $found;
}

/** The editor's preview of a block, as the block editor asks for it. */
function previewBlock(string $name, array $attributes = []): WP_REST_Response|WP_Error
{
    $request = new WP_REST_Request('GET', RestBlockPreview::RENDERER_ROUTE.$name);
    $request->set_query_params(['context' => 'edit', 'attributes' => $attributes]);

    return rest_get_server()->dispatch($request);
}

/** An administrator, logged in for the test. */
function logInAdministrator(): int
{
    $users = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
    $id = (int) ($users[0] ?? 0);
    wp_set_current_user($id);

    return $id;
}

/** The theme of tests/Fixtures/theme, installed and activated as the site's theme (see README.md, Development). */
const HEXABLOCK_TEST_THEME = 'hexablock-test-theme';

/** A user with the editor role, who may edit posts but not administer the site, logged in for the test. */
function logInEditor(): int
{
    $id = username_exists('hexablock-editor') ?: wp_insert_user([
        'user_login' => 'hexablock-editor',
        'user_pass' => wp_generate_password(),
        'user_email' => 'hexablock-editor@example.com',
        'role' => 'editor',
    ]);

    if ($id instanceof WP_Error) {
        throw new RuntimeException($id->get_error_message());
    }

    wp_set_current_user((int) $id);

    return (int) $id;
}

/**
 * Loads WordPress in a PHP process of its own (tests/Integration/Processes/wordpress.php), for what a running WordPress
 * cannot do again: load the plugin's main file late, or let another plugin take a block's name first. Nothing of the
 * repository is loaded in that process: WordPress and the plugin load their own classes.
 *
 * @return array<string, mixed> what the process reports
 */
function runWordPressProcess(string $scenario): array
{
    $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/Processes/wordpress.php').' '.escapeshellarg($scenario).' 2>&1';
    $output = [];
    exec($command, $output, $status);
    $output = implode("\n", $output);

    if ($status !== 0 || preg_match('/^HEXABLOCK_RESULT:(.+)$/m', $output, $match) !== 1) {
        throw new RuntimeException("The WordPress process ({$scenario}) failed with status {$status}:\n{$output}");
    }

    return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
}
