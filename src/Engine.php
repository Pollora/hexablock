<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin;

use Pollora\HexaBlock\Core\Domain\Override\OverridableBlock;
use Pollora\HexaBlock\Core\Infrastructure\Editor\BlockEditor;
use Pollora\HexaBlock\Core\Infrastructure\Editor\EditorRuntime;

/**
 * The only class of the plugin that calls hexablock-core.
 *
 * The API it uses (`BlockEditor::listen()`, `renderCallback()`, the `hexablock-block-editor` handle) comes from a pull
 * request of the core that is not merged yet (Pollora/hexablock-core#36), and the single entry point of
 * Pollora/hexablock-core#43 will replace it: when the core moves, only this class changes.
 */
final class Engine
{
    /** The script handle of the core's editor runtime, which the shared editor script depends on. */
    public const string EDITOR_HANDLE = EditorRuntime::HANDLE;

    private ?BlockEditor $editor = null;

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
