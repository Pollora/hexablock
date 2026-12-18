<?php

/**
 * Plugin Name:       HexaBlock
 * Plugin URI:        https://github.com/Pollora/hexablock
 * Description:       A collection of ready-to-use, unopinionated Gutenberg blocks for any WordPress project (classic, Bedrock, block themes, Pollora). Override only what you need.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            Amphibee
 * Author URI:        https://pollora.dev/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hexablock
 */

declare(strict_types=1);

use Pollora\HexaBlock\Plugin\Plugin;

defined('ABSPATH') || exit;

// Up to Plugin::boot(), this file is read by any PHP WordPress runs on (7.2 and later): no syntax newer than PHP 7.2.
// WordPress refuses to activate the plugin on an older PHP, but it can already be active (PHP downgraded by the host,
// active_plugins written by hand, a mu-plugin loader): nothing is loaded then, not even Composer's autoloader, whose
// platform check would stop the whole site.
if (PHP_VERSION_ID < 80300) { // @phpstan-ignore smaller.alwaysFalse (PHPStan reads PHP ^8.3 from composer.json; this check is for an older PHP)
    add_action('admin_notices', static function (): void {
        if (current_user_can('activate_plugins')) {
            /* translators: %s: the PHP version of the site */
            echo '<div class="notice notice-error"><p>'.esc_html(sprintf(__('HexaBlock requires PHP 8.3 or later; this site runs PHP %s. The plugin does nothing until PHP is updated.', 'hexablock'), PHP_VERSION)).'</p></div>';
        }
    });

    return;
}

// Installed alone (zip, git), the plugin carries its own dependencies; installed by Composer (Bedrock), the site's
// autoloader has already loaded them.
if (is_file(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

if (! class_exists(Plugin::class)) {
    add_action('admin_notices', static function (): void {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p>'.esc_html__('HexaBlock cannot start: its PHP dependencies are missing. Run "composer install" in the plugin folder, or install the plugin with Composer.', 'hexablock').'</p></div>';
        }
    });

    return;
}

Plugin::boot(__FILE__);
