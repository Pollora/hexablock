<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin;

/**
 * The editor script of the whole collection, one bundle for every block: resources/js/editor.js, built by Vite into
 * build/editor/ (`npm run build`), as one classic script.
 *
 * It is registered under {@see self::HANDLE}, which each block names as its `editorScript` in its block.json, so
 * WordPress loads it once in the editor whatever the number of blocks. Its dependencies are the core's editor runtime
 * ({@see Engine::EDITOR_HANDLE}) and the WordPress scripts the build found (`editor.deps.json`, written by
 * `@roots/vite-plugin`): React and the `@wordpress/*` packages stay WordPress's own.
 */
final readonly class EditorScript
{
    /** The handle blocks name as their `editorScript`. */
    public const string HANDLE = 'hexablock-editor';

    /** The directory of the editor build, relative to the plugin (vite.config.js, mode "editor"). */
    public const string BUILD_DIRECTORY = 'build/editor';

    /** The entry of the bundle, as Vite's manifest names it. */
    public const string ENTRY = 'resources/js/editor.js';

    /** The manifest entry of the WordPress dependencies of the build. */
    private const string DEPENDENCIES = 'editor.deps.json';

    /**
     * @param  string  $pluginFile  the plugin's main file, from which URLs are built
     * @param  string  $buildDirectory  the absolute path of the build directory
     */
    public function __construct(
        private string $pluginFile,
        private string $buildDirectory,
    ) {}

    /**
     * Registers the handle, unless it is already registered. Without a build, or with a manifest whose script is not
     * in the build (a partial deployment), nothing is registered, and users who may activate plugins see a notice in
     * the administration.
     */
    public function register(): bool
    {
        if (wp_script_is(self::HANDLE, 'registered')) {
            return true;
        }

        $manifest = $this->readJson($this->buildDirectory.'/manifest.json');
        $entry = $manifest[self::ENTRY] ?? null;

        $file = is_array($entry) && isset($entry['file']) && is_string($entry['file']) ? $entry['file'] : '';
        $url = $this->isBuilt($file) ? plugins_url(self::BUILD_DIRECTORY.'/'.$file, $this->pluginFile) : '';

        if ($url === '') {
            add_action('admin_notices', [$this, 'missingBuildNotice']);

            return false;
        }

        return wp_register_script(
            self::HANDLE,
            $url,
            [Engine::EDITOR_HANDLE, ...$this->dependencies($manifest)],
            null, // the file name carries a hash of its content
            true,
        );
    }

    /**
     * Whether the file the manifest names is a file of the build: present, and inside the build directory.
     */
    private function isBuilt(string $file): bool
    {
        if ($file === '' || str_contains('/'.str_replace('\\', '/', $file).'/', '/../')) {
            return false;
        }

        return is_file($this->buildDirectory.'/'.$file);
    }

    /**
     * Hooked on `admin_notices` when the build is missing.
     */
    public function missingBuildNotice(): void
    {
        if (! current_user_can('activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('HexaBlock: the editor script is not built, so its blocks cannot be edited. Build it with "npm ci && npm run build" (see README.md), or install a built copy.', 'hexablock'),
        );
    }

    /**
     * The WordPress scripts the build imports, from `editor.deps.json`.
     *
     * @param  array<mixed>  $manifest
     * @return list<non-empty-string>
     */
    private function dependencies(array $manifest): array
    {
        $entry = $manifest[self::DEPENDENCIES] ?? null;

        if (! is_array($entry) || ! isset($entry['file']) || ! is_string($entry['file'])) {
            return [];
        }

        $handles = [];

        foreach ($this->readJson($this->buildDirectory.'/'.$entry['file']) as $handle) {
            if (is_string($handle) && $handle !== '' && ! in_array($handle, $handles, true)) {
                $handles[] = $handle;
            }
        }

        return $handles;
    }

    /**
     * @return array<mixed> the decoded file, or an empty array when it is missing or invalid
     */
    private function readJson(string $file): array
    {
        $json = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : [];
    }
}
