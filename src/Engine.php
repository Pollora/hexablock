<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin;

use Pollora\HexaBlock\Core\Blocks as CoreBlocks;
use Pollora\HexaBlock\Core\Domain\Override\OverridableBlock;
use Pollora\HexaBlock\Core\Infrastructure\Editor\BlockEditor;
use Pollora\HexaBlock\Core\Infrastructure\Editor\EditorRuntime;

/**
 * The only class of the plugin that calls hexablock-core.
 *
 * It starts the core piece by piece: the merge of block metadata (`Blocks::boot()`), the editor preview and runtime
 * (`BlockEditor::listen()`), the render callback of each block. The core's single entry point, which comes after its
 * election of one copy among several (follow-up of Pollora/hexablock-core#30), will replace these calls: when it lands,
 * only this class changes.
 */
final class Engine
{
    /** The script handle of the core's editor runtime, which the shared editor script depends on. */
    public const string EDITOR_HANDLE = EditorRuntime::HANDLE;

    private ?BlockEditor $editor = null;

    private bool $mergingMetadata = false;

    /**
     * Hooks the core's merge of block metadata into WordPress (`Blocks::boot()`): the partial `block.json` files of the
     * override chain (`{theme}/hexablock/{block}/block.json`...) are merged into each block when WordPress reads its
     * `block.json`. Must run before the blocks are registered, so from the main file, not from a hook. Once: a second
     * call changes nothing, and a `Blocks::boot()` made by a theme or another plugin is kept.
     */
    public function mergeMetadata(): void
    {
        if ($this->mergingMetadata) {
            return;
        }

        CoreBlocks::boot();
        $this->mergingMetadata = true;
    }

    public function isMergingMetadata(): bool
    {
        return $this->mergingMetadata;
    }

    /**
     * Starts the core: its preview of server-rendered blocks and its editor runtime. Once: a second call changes
     * nothing.
     */
    public function listen(): void
    {
        $this->editor();
    }

    public function isListening(): bool
    {
        return $this->editor instanceof BlockEditor;
    }

    /**
     * Registers a block whose view the core renders, on the page and in the editor.
     *
     * @param  string  $name  the block's name, as its block.json gives it
     * @param  string  $directory  the block's directory, which holds its block.json
     */
    public function registerBlock(string $name, string $directory): void
    {
        register_block_type($directory, [
            'render_callback' => $this->editor()->renderCallback(new OverridableBlock($name, $directory)),
        ]);
    }

    private function editor(): BlockEditor
    {
        return $this->editor ??= (new BlockEditor)->listen();
    }
}
