<p align="center">
  <a href="https://github.com/Pollora/hexablock/actions/workflows/harness.yml"><img src="https://github.com/Pollora/hexablock/actions/workflows/harness.yml/badge.svg" alt="Harness"></a>
  <a href="https://github.com/Pollora/hexablock/actions/workflows/wordpress.yml"><img src="https://github.com/Pollora/hexablock/actions/workflows/wordpress.yml/badge.svg" alt="WordPress matrix"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/Pollora/hexablock" alt="License"></a>
</p>

# hexablock

A collection of ready-to-use, unopinionated Gutenberg blocks for any WordPress project (classic, Bedrock, block themes, Pollora). Override only what you need.

> Part of [Pollora](https://pollora.dev). The blocks are rendered and overridden by [hexablock-core](https://github.com/Pollora/hexablock-core), which has no dependency on Laravel: the plugin runs the same in a classic theme, a block theme, a Bedrock site or a Pollora project.

**Status:** under construction. The plugin, its build and its test matrix are in place; it ships **no block yet**. The first blocks come with [#4](https://github.com/Pollora/hexablock/issues/4) and [#5](https://github.com/Pollora/hexablock/issues/5).

## Requirements

| | Supported | Tested in CI |
| --- | --- | --- |
| PHP | 8.3 and later | 8.3, 8.4, 8.5 |
| WordPress | 6.8 and later | 6.8, 6.9, 7.0, 7.1, 7.2 |
| Node (to build) | 20.19 and later | 20, 22, 24 |

## Installation

The plugin is `hexablock/hexablock.php`, Composer package `pollora/hexablock` (type `wordpress-plugin`). Activate it as any plugin.

**From the repository** (a classic site). Build it **outside** the folder the web server serves, then copy it without the build tools: `npm ci` puts `node_modules/` (Vite, `laravel-vite-plugin`...) in the folder, and nothing of it belongs on a public site.

```bash
git clone https://github.com/Pollora/hexablock.git && cd hexablock
composer install --no-dev
npm ci && npm run build
rsync -a --exclude node_modules --exclude .git ./ /path/to/wordpress/wp-content/plugins/hexablock/
```

Built in place instead, delete `node_modules/` after the build. Both are stopgaps until the distributable zip of [#8](https://github.com/Pollora/hexablock/issues/8), which carries the build and prefixed dependencies.

The plugin loads its own `vendor/autoload.php`. In the plugins folder, it may be a symbolic link: the URL of its script is built by WordPress from the link, as for any plugin. **Limit:** loaded as a **mu-plugin** through a symbolic link (a file of `wp-content/mu-plugins/` that requires `hexablock/hexablock.php`, where `hexablock/` is a link), the URL of the editor script is wrong: WordPress knows the real path of a mu-plugin file, not of a folder linked next to it.

**With Composer (Bedrock)**: hexablock and hexablock-core are not on Packagist yet, so the site's `composer.json` declares both repositories (Composer reads repositories from the root package only):

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/Pollora/hexablock" },
        { "type": "vcs", "url": "https://github.com/Pollora/hexablock-core", "no-api": true }
    ],
    "require": {
        "pollora/hexablock": "dev-main"
    },
    "minimum-stability": "dev",
    "prefer-stable": true
}
```

`composer/installers` puts the plugin in `web/app/plugins/hexablock/`, and its dependencies go to the site's `vendor/`, which Bedrock loads: the plugin has no `vendor/` of its own and needs none. The build is not in the repository: build the same version of the plugin outside `web/` (as above) and copy its `build/` folder into `web/app/plugins/hexablock/` after each install or update, until the release archives of #8.

**hexablock-core is required as `dev-main`, for now.** It has no release yet, so `composer.json` requires `pollora/hexablock-core` as `dev-main`; the constraint becomes a version constraint at the core's first release. Until then, an install gets whatever the core's `main` holds (no `composer.lock` is committed: the plugin is a package, its site locks).

If the dependencies are missing (neither the plugin's `vendor/` nor a site autoloader), the plugin starts nothing and shows an error notice to users who can activate plugins. On a PHP older than 8.3 (WordPress refuses to activate it there, but a host can downgrade PHP under an active plugin), it loads nothing, not even its autoloader, and shows the same kind of notice: the rest of the site keeps running.

## What the plugin does

As soon as its main file loads, before `init`, it hooks the merge of block metadata of hexablock-core (`Blocks::boot()`): a partial `block.json` of the override chain, such as `{theme}/hexablock/{block}/block.json`, is merged into the block's own when the block is registered. Then, on `init` (after the plugins and the theme have loaded), or at once when its main file is loaded after `init` (a late loader, whose blocks get the merge too); once per request even if its main file is included twice:

1. it starts hexablock-core (`BlockEditor::listen()`): the editor preview of server-rendered blocks and the core's editor runtime, the script handle `hexablock-block-editor`;
2. it registers the editor script of the whole collection, handle **`hexablock-editor`**, from `build/editor/manifest.json`. It depends on `hexablock-block-editor` and on the WordPress scripts the build uses (`editor.deps.json`); React and `@wordpress/*` are WordPress's own, never bundled. Without a build, or when the manifest names a file the build does not hold (a partial deployment), nothing is registered and users who can activate plugins see a notice;
3. it registers each block of `resources/views/blocks/`, in the order of their folder names, with the core's render callback: the block's view is found through the core's override chain, on the page and in the editor's preview. A block whose name another plugin registered first is left to that plugin. Skipped, with a warning under `WP_DEBUG`: a `block.json` without a valid name, a block whose `editorScript` is not `"hexablock-editor"`, a block with an `index.js` (see below).

**What a theme overrides, without code.** A theme puts files in `hexablock/{block}/`, where `{block}` is the block's name without `hexablock/` (`hexablock/card` → `{theme}/hexablock/card/`), and the plugin uses them with nothing to call:

- a partial `block.json`, merged into the block's (for example a keyword, or another default value for an attribute): the registered block, the editor and the page all see the result;
- a `render.php` that replaces the block's view, on the page and in the editor's preview.

A theme or a plugin can also swap a view with the `pollora/hexablock/view` filter of the core, even when the callback is added after the blocks are registered. The override chain and its rules are those of [hexablock-core](https://github.com/Pollora/hexablock-core#readme). A theme **cannot configure the engine** itself: the plugin starts the core with its default override chain and view engine (`render.php`), so there is no override directory of its own and no other view engine for now.

**Limits, until the single entry point of hexablock-core** (follow-up of [Pollora/hexablock-core#30](https://github.com/Pollora/hexablock-core/issues/30)). The plugin does not wire yet the core's overrides of block styles and scripts (`style.css`, `editor.css`, `view.js` in `{theme}/hexablock/{block}/`) nor the `theme.json` defaults of the blocks: a theme's files of that kind are not used. They come with that entry point, which replaces the separate calls the plugin makes to the core today.

**Another plugin that embeds hexablock-core.** Only an **identical** copy of hexablock-core can coexist with the plugin's today: the editor runtime stays registered once and each block renders once. With a **different version** of the core in another plugin, PHP loads each class from whichever copy asks for it first, so the two versions' classes mix and can fail (a method one version has and the other lacks). Choosing a single engine among several copies is the core's job ([Pollora/hexablock-core#43](https://github.com/Pollora/hexablock-core/issues/43)); the zip of [#8](https://github.com/Pollora/hexablock/issues/8), with prefixed dependencies, keeps the plugin's copy apart.

## Writing a block

A block is a folder of `resources/views/blocks/`:

```
resources/views/blocks/card/
├── block.json   name, attributes, supports... and "editorScript": "hexablock-editor"
├── render.php   the view, rendered by hexablock-core (no "render" key in block.json)
└── edit.js      or edit.jsx: registers the block in the editor
```

```php
<?php
// resources/views/blocks/card/render.php: $attributes, $content and $block come from hexablock-core

declare(strict_types=1);

defined('ABSPATH') || exit; // requested directly, outside WordPress: print nothing

$title = is_string($attributes['title'] ?? null) ? $attributes['title'] : '';
?>
<section <?= get_block_wrapper_attributes(['class' => 'card']) ?>>
    <h2 class="card__title"><?= esc_html($title) ?></h2>
</section>
```

```js
// resources/views/blocks/card/edit.js
import { registerServerBlock } from '../../../js/core.js';
import metadata from './block.json';

registerServerBlock(metadata);
```

`registerServerBlock()` registers the block with the edit and save of the core's runtime; its second argument takes more settings (`icon`, `example`...). Keep `attributes`, `supports`, `styles` and `variations` in `block.json`.

**One editor script for the whole collection.** `resources/js/editor.js` imports the `edit.js` of every block, so the build makes a single script, loaded once in the editor whatever the number of blocks: React contexts and third-party libraries are shared by every block. A block therefore names `"hexablock-editor"` as its `editorScript` and has **no `index.js`** (nor `.jsx`, `.ts`, `.tsx`): `@pollora/vite-config` builds each `index.js` as a separate ES module, which WordPress cannot load as an editor script. The build fails on one, naming it, and the plugin does not register such a block.

## Build

```bash
npm ci
npm run build   # the editor script into build/editor/, the blocks' own files into build/
npm run watch   # rebuilds on each change
```

`npm run build` (`scripts/build.js`) runs two builds of [`@pollora/vite-config`](https://www.npmjs.com/package/@pollora/vite-config) (`type: 'plugin'`, `layout: 'standalone'`), both in `vite.config.js`:

- **the editor script**, `resources/js/editor.js`, into `build/editor/` with its own `manifest.json`: one **classic script** (format `iife`, a single file that imports and exports nothing), whatever the blocks contain. Built with the blocks' `view.js` in one build, a module both import would be split into a shared chunk and the editor script would become an ES module, which WordPress loads as a classic script and cannot run. The build fails if the result is not one classic script. `@roots/vite-plugin` maps `@wordpress/*` and React to WordPress's globals;
- **what each block loads on its own** (`view.js`, `style.css`, `editor.css`, with `blocks: true`), into `build/`, run only when a block has such a file.

`laravel-vite-plugin`, a dependency of `@pollora/vite-config`, is a build tool only: nothing of it is in `build/`, and the plugin's PHP has no Laravel dependency.

**Limits.** The Vite dev server (`npm run dev`, `hot` file) is not supported: it serves ES modules, and the plugin always loads `build/`. The blocks' `view.js`, `style.css` and `editor.css` are built, but nothing loads them yet: block assets come with the collection's CSS ([#3](https://github.com/Pollora/hexablock/issues/3)) and the core's asset handling.

## Development

```bash
composer test:unit          # Pest, WordPress stubbed with Brain Monkey
composer test:integration   # Pest against a real WordPress where the plugin is installed (see below)
composer phpstan            # PHPStan, level max
composer lint               # Pint
composer qa                 # every gate of the Pollora harness, as CI runs them
npm run test:js             # builds a copy of the plugin with the test blocks and runs its editor script
```

The integration suite runs against a WordPress where the plugin is installed and active, as a site has it:

```bash
tests/bin/fixture-plugin.sh /tmp/hexablock --with-vendor     # the plugin, built with the test blocks of tests/Fixtures/blocks
ln -s /tmp/hexablock /path/to/wordpress/wp-content/plugins/hexablock
wp plugin activate hexablock --path=/path/to/wordpress
cp -R tests/Fixtures/theme /path/to/wordpress/wp-content/themes/hexablock-test-theme   # a theme that overrides test blocks
wp theme activate hexablock-test-theme --path=/path/to/wordpress
WP_PATH=/path/to/wordpress HEXABLOCK_LAYOUT=symlink composer test:integration
```

`tests/bin/bedrock-site.sh` builds a Bedrock site that requires the plugin with Composer, with the test theme active (`HEXABLOCK_LAYOUT=bedrock`). A few tests load WordPress again in a PHP process of their own (the main file loaded after `init`, a block name taken by another plugin). The test blocks and the test theme live in `tests/` only and never ship.

The repository follows the [Pollora harness](https://github.com/Pollora/harness), profile `wp-plugin`: `AGENTS.md` lists the rules it checks. CI runs them in `.github/workflows/harness.yml`; `.github/workflows/wordpress.yml` builds the editor script and runs the integration suite on every supported WordPress and PHP version, through a symbolic link and in a Bedrock site, with and without `WP_DEBUG`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
