<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin;

use Pollora\HexaBlock\Core\Domain\Exceptions\InvalidOverridableBlockException;
use WP_Block_Type_Registry;

/**
 * The blocks of the collection: each folder of resources/views/blocks/ that holds a block.json.
 *
 * A stopgap until hexablock-core registers blocks itself (Pollora/hexablock-core#8, or the core's single entry point,
 * follow-up of Pollora/hexablock-core#30): it only finds the folders and hands each one to the engine.
 */
final readonly class Blocks
{
    /** Where the blocks live, relative to the plugin: the folder @pollora/vite-config builds the blocks of. */
    public const string DIRECTORY = 'resources/views/blocks';

    /** Editor entries a block may not have: the build would make each one a script of its own (vite.config.js). */
    private const array INDEX_FILES = ['index.js', 'index.jsx', 'index.ts', 'index.tsx'];

    public function __construct(
        private string $directory,
        private Engine $engine,
    ) {}

    /**
     * Registers every block of the folder, in the order of their folder names. A block whose name is already
     * registered (by another plugin) is left to it. Skipped, with a warning under WP_DEBUG: a block.json without a
     * valid name, a block whose `editorScript` is not the shared editor script, a block with an index file.
     */
    public function register(): void
    {
        $registry = WP_Block_Type_Registry::get_instance();

        foreach ($this->metadataFiles() as $file) {
            $metadata = $this->metadataIn($file);
            $name = $this->nameIn($metadata);

            if ($name === null) {
                $this->warn(sprintf('HexaBlock: %s has no valid block name; the block is not registered.', $file));

                continue;
            }

            if (! $this->usesSharedEditorScript($metadata)) {
                $this->warn(sprintf('HexaBlock: %s must name "%s" as its editorScript, the editor script of the whole collection; the block is not registered.', $file, EditorScript::HANDLE));

                continue;
            }

            $index = $this->indexFileIn(dirname($file));

            if ($index !== null) {
                $this->warn(sprintf('HexaBlock: %s is an editor script of its own; a block\'s editor code goes in edit.js. The block is not registered.', $index));

                continue;
            }

            if ($registry->is_registered($name)) {
                continue;
            }

            try {
                $this->engine->registerBlock($name, dirname($file));
            } catch (InvalidOverridableBlockException $exception) {
                $this->warn(sprintf('HexaBlock: %s; the block is not registered.', $exception->getMessage()));
            }
        }
    }

    /**
     * @return list<string> the block.json files of the folder, in the order of their folder names
     */
    private function metadataFiles(): array
    {
        if (! is_dir($this->directory)) {
            return [];
        }

        // scandir(), not glob(): a path may hold [, * or ?, which glob() reads as patterns.
        $entries = scandir($this->directory);
        $files = [];

        foreach ($entries === false ? [] : $entries as $entry) {
            $file = $this->directory.'/'.$entry.'/block.json';

            if ($entry !== '.' && $entry !== '..' && is_file($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * @return array<mixed> the decoded block.json, or an empty array when it is unreadable or not an object
     */
    private function metadataIn(string $file): array
    {
        // Read here rather than with wp_json_file_decode(), which raises a notice on invalid JSON even without WP_DEBUG.
        $json = is_readable($file) ? file_get_contents($file) : false;
        $metadata = is_string($json) ? json_decode($json, true) : null;

        return is_array($metadata) ? $metadata : [];
    }

    /**
     * @param  array<mixed>  $metadata
     */
    private function nameIn(array $metadata): ?string
    {
        $name = $metadata['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Whether `editorScript` is the shared editor script: its handle, alone, as a string or a list (both forms
     * WordPress accepts).
     *
     * @param  array<mixed>  $metadata
     */
    private function usesSharedEditorScript(array $metadata): bool
    {
        $editorScript = $metadata['editorScript'] ?? null;

        return $editorScript === EditorScript::HANDLE || $editorScript === [EditorScript::HANDLE];
    }

    private function indexFileIn(string $directory): ?string
    {
        foreach (self::INDEX_FILES as $file) {
            if (is_file($directory.'/'.$file)) {
                return $directory.'/'.$file;
            }
        }

        return null;
    }

    /**
     * A warning in debug mode only: wp_trigger_error() does nothing without WP_DEBUG. It names the WordPress function
     * the block was not given to.
     */
    private function warn(string $message): void
    {
        wp_trigger_error('register_block_type', $message, E_USER_WARNING);
    }
}
