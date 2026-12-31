<?php

declare(strict_types=1);

namespace Pollora\HexaBlock\Plugin;

/**
 * Starts the plugin, once per request, whatever the number of times its main file is included.
 *
 * When the main file loads, the core's merge of block metadata is hooked at once ({@see Engine::mergeMetadata()}): it
 * must be in place before any block is registered. The rest happens on `init`, after the plugins and the theme have
 * loaded, the hook WordPress registers blocks on:
 *
 * 1. hexablock-core starts listening ({@see Engine::listen()});
 * 2. the shared editor script is registered ({@see EditorScript});
 * 3. the blocks of the collection are registered ({@see Blocks}).
 *
 * A theme overrides a block with files of its own (`{theme}/hexablock/{block}/`) or with the `pollora/hexablock/*`
 * filters of the core; it cannot configure the engine itself (override directories, view engines).
 */
final class Plugin
{
    public const string VERSION = '0.1.0';

    /** The hook the plugin starts on, and its priority. */
    public const string HOOK = 'init';

    public const int PRIORITY = 10;

    private static ?self $instance = null;

    private function __construct(
        private readonly string $file,
        private readonly Engine $engine,
    ) {}

    /**
     * Starts the plugin from its main file: hooks the merge of block metadata at once, then starts the rest on `init`,
     * or at once when `init` has already run (a loader that includes the main file late). A second call (the main file
     * included again) changes nothing.
     */
    public static function boot(string $file): self
    {
        if (self::$instance instanceof self) {
            return self::$instance;
        }

        self::$instance = new self($file, new Engine);
        self::$instance->engine->mergeMetadata();

        if (did_action(self::HOOK) > 0) {
            self::$instance->start();
        } else {
            add_action(self::HOOK, [self::$instance, 'start'], self::PRIORITY);
        }

        return self::$instance;
    }

    /** The running plugin, or null before {@see self::boot()}. */
    public static function instance(): ?self
    {
        return self::$instance;
    }

    /** The path of the plugin's main file. */
    public function file(): string
    {
        return $this->file;
    }

    /** The directory of the plugin, without a trailing slash. */
    public function directory(): string
    {
        return dirname($this->file);
    }

    public function engine(): Engine
    {
        return $this->engine;
    }

    /**
     * Hooked on `init`: starts the engine, registers the shared editor script, then the blocks.
     */
    public function start(): void
    {
        $this->engine->listen();
        (new EditorScript($this->file, $this->directory().'/'.EditorScript::BUILD_DIRECTORY))->register();
        (new Blocks($this->directory().'/'.Blocks::DIRECTORY, $this->engine))->register();
    }
}
