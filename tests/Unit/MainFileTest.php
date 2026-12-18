<?php

declare(strict_types=1);

use Pollora\HexaBlock\Plugin\Tests\Unit\Support\TemporaryDirectory;

/*
 * The plugin's main file, run in a PHP process of its own with the few WordPress functions it may call: without its
 * dependencies (a copy without vendor/, and no site autoloader), it must not break the site.
 */
function runMainFile(string $directory, string $user): string
{
    $script = $directory.'/run.php';
    file_put_contents($script, <<<PHP
        <?php
        define('ABSPATH', '/wordpress/');
        \$actions = [];
        function add_action(string \$hook, callable \$callback): void { \$GLOBALS['actions'][\$hook][] = \$callback; }
        function current_user_can(string \$capability): bool { return \$capability === 'activate_plugins' && '{$user}' === 'administrator'; }
        function esc_html__(string \$text): string { return htmlspecialchars(\$text, ENT_QUOTES); }
        require __DIR__.'/hexablock.php';
        echo 'hooks:'.implode(',', array_keys(\$actions)).'|';
        foreach (\$actions['admin_notices'] ?? [] as \$callback) { \$callback(); }
        PHP);

    $output = [];
    exec(escapeshellarg(PHP_BINARY).' -d display_errors=1 -d error_reporting=-1 '.escapeshellarg($script).' 2>&1', $output);

    return implode("\n", $output);
}

beforeEach(function (): void {
    $this->plugin = new TemporaryDirectory;
    copy(dirname(__DIR__, 2).'/hexablock.php', $this->plugin->path.'/hexablock.php');
});

afterEach(function (): void {
    $this->plugin->remove();
});

it('tells administrators that its dependencies are missing, and starts nothing', function (): void {
    expect(runMainFile($this->plugin->path, 'administrator'))
        ->toBe('hooks:admin_notices|<div class="notice notice-error"><p>HexaBlock cannot start: its PHP dependencies are missing. Run &quot;composer install&quot; in the plugin folder, or install the plugin with Composer.</p></div>');
});

it('shows nothing to users who may not activate plugins', function (): void {
    expect(runMainFile($this->plugin->path, 'editor'))->toBe('hooks:admin_notices|');
});

it('exits when loaded outside WordPress', function (): void {
    $output = [];
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->plugin->path.'/hexablock.php').' 2>&1', $output, $status);

    expect($status)->toBe(0)
        ->and($output)->toBe([]);
});
