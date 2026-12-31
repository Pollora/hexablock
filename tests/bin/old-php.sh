#!/bin/sh
# The plugin's main file on a PHP older than 8.3 (a host that downgrades PHP, a plugin activated by hand): it must
# load nothing, show the administrators a notice, and leave the site running. Run it with the old PHP:
#
#   tests/bin/old-php.sh [php binary]
#
# vendor/autoload.php is a stand-in that stops the process, as Composer's platform check does on a too old PHP.
set -eu

php=${1:-php}
root=$(cd "$(dirname "$0")/../.." && pwd)
plugin=$(mktemp -d)
trap 'rm -rf "$plugin"' EXIT

cp "$root/hexablock.php" "$plugin/"
mkdir "$plugin/vendor"
printf '%s\n' '<?php' 'echo "Composer detected issues in your platform";' 'exit(1);' > "$plugin/vendor/autoload.php"

# Only syntax every PHP 7 reads: this file runs where the plugin cannot.
cat > "$plugin/run.php" <<'PHP'
<?php
define('ABSPATH', '/wordpress/');
$actions = array();
function add_action($hook, $callback) { $GLOBALS['actions'][$hook][] = $callback; }
function current_user_can($capability) { return $capability === 'activate_plugins'; }
function __($text) { return $text; }
function esc_html__($text) { return htmlspecialchars($text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES); }
require __DIR__ . '/hexablock.php';
echo 'hooks:' . implode(',', array_keys($actions)) . '|';
foreach (isset($actions['admin_notices']) ? $actions['admin_notices'] : array() as $callback) { call_user_func($callback); }
echo '|site still running';
PHP

"$php" -l "$plugin/hexablock.php" > /dev/null
version=$("$php" -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "." . PHP_RELEASE_VERSION;')
output=$("$php" -d display_errors=1 -d error_reporting=-1 "$plugin/run.php" 2>&1) || true
expected="hooks:admin_notices|<div class=\"notice notice-error\"><p>HexaBlock requires PHP 8.3 or later; this site runs PHP $version. The plugin does nothing until PHP is updated.</p></div>|site still running"

if [ "$output" != "$expected" ]; then
    printf 'PHP %s: unexpected output\n  expected: %s\n  got:      %s\n' "$version" "$expected" "$output" >&2
    exit 1
fi

echo "PHP $version: notice only, nothing loaded."
