#!/bin/sh
# Builds a Bedrock site that installs the plugin with Composer, as a Bedrock project does: the plugin in
# web/app/plugins/hexablock/ (composer/installers), its dependencies in the site's vendor/, WordPress in web/wp/ and the
# content directory moved to web/app/. Then installs WordPress, activates the plugin, and installs and activates the test
# theme of tests/Fixtures/theme (hexablock-test-theme), which the integration suite expects.
#
#   tests/bin/bedrock-site.sh <site> <plugin> [wordpress version]
#
# <plugin> is a built copy of the plugin without vendor/ (tests/bin/fixture-plugin.sh <plugin>). The database comes
# from DB_HOST, DB_NAME, DB_USER and DB_PASSWORD; WP_DEBUG=false turns debug mode off (it is on otherwise). Needs
# composer and wp (WP-CLI).
set -eu

root=$(cd "$(dirname "$0")/../.." && pwd)
site=${1:?usage: bedrock-site.sh <site> <plugin> [wordpress version]}
plugin=$(cd "${2:?usage: bedrock-site.sh <site> <plugin> [wordpress version]}" && pwd)
version=${3:-latest}

rm -rf "$site"
mkdir -p "$site/web/app/plugins" "$site/web/app/mu-plugins" "$site/web/app/themes"
site=$(cd "$site" && pwd)

cat > "$site/composer.json" <<JSON
{
    "name": "acme/bedrock-site",
    "type": "project",
    "repositories": [
        { "type": "path", "url": "$plugin", "options": { "symlink": false } },
        { "type": "vcs", "url": "https://github.com/Pollora/hexablock-core", "no-api": true }
    ],
    "require": {
        "composer/installers": "^2.3",
        "pollora/hexablock": "*@dev"
    },
    "extra": {
        "installer-paths": {
            "web/app/mu-plugins/{\$name}/": ["type:wordpress-muplugin"],
            "web/app/plugins/{\$name}/": ["type:wordpress-plugin"],
            "web/app/themes/{\$name}/": ["type:wordpress-theme"]
        }
    },
    "minimum-stability": "dev",
    "prefer-stable": true,
    "config": {
        "allow-plugins": { "composer/installers": true }
    }
}
JSON

composer install --working-dir="$site" --no-interaction --no-progress --prefer-dist

# Bedrock's own mu-plugin: the default themes stay in web/wp/wp-content/themes.
cat > "$site/web/app/mu-plugins/register-theme-directory.php" <<'PHP'
<?php

if (! defined('WP_DEFAULT_THEME')) {
    register_theme_directory(ABSPATH.'wp-content/themes');
}
PHP

# What Bedrock's config/application.php does, in one file: the site's autoloader, then the moved directories.
cat > "$site/web/wp-config.php" <<'PHP'
<?php

require_once dirname(__DIR__).'/vendor/autoload.php';

define('DB_NAME', getenv('DB_NAME') ?: 'wordpress');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: 'root');
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'wp_';

define('WP_HOME', 'http://localhost');
define('WP_SITEURL', WP_HOME.'/wp');
define('WP_CONTENT_DIR', __DIR__.'/app');
define('WP_CONTENT_URL', WP_HOME.'/app');

defined('WP_DEBUG') || define('WP_DEBUG', getenv('WP_DEBUG') !== 'false');
defined('WP_DEBUG_LOG') || define('WP_DEBUG_LOG', WP_DEBUG);
defined('WP_DEBUG_DISPLAY') || define('WP_DEBUG_DISPLAY', false);
defined('DISABLE_WP_CRON') || define('DISABLE_WP_CRON', true);

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__.'/wp/');
}

require_once ABSPATH.'wp-settings.php';
PHP

wp core download --path="$site/web/wp" --version="$version" --force
wp core install --path="$site/web/wp" --url=http://localhost --title=Bedrock --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp plugin activate hexablock --path="$site/web/wp"
cp -R "$root/tests/Fixtures/theme" "$site/web/app/themes/hexablock-test-theme"
wp theme activate hexablock-test-theme --path="$site/web/wp"
