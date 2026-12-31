<?php

declare(strict_types=1);
use Pest\Mutate\Support\StreamWrapper;

/**
 * Bootstrap of the UNIT suite (phpunit.xml.dist): Composer's autoloader, then the doubles of WordPress classes the unit
 * tests need.
 *
 * Declare the doubles here, never in tests/Pest.php: Pest loads that file in EVERY run, the integration suite included,
 * before the PHPUnit bootstrap, and a double declared there collides with the real WordPress ("Cannot redeclare class").
 */

/*
 * Mutation testing (vendor/bin/pollora-qa check --mutation): Pest serves the mutant of a file through a stream wrapper on
 * file://, which Patchwork (loaded by Brain Monkey) breaks. When Pest's wrapper is there, give file:// back before
 * Patchwork loads, and load the mutant here. The harness's own fix (README of pollora/harness, "A score needs proof that
 * mutants load"); it changes nothing outside a mutation run.
 */
$mutating = is_string(getenv('PEST_MUTATION_TESTING')) && class_exists(StreamWrapper::class);

if ($mutating) {
    $handle = fopen(__FILE__, 'r');
    $wrapped = $handle !== false
        && (stream_get_meta_data($handle)['wrapper_data'] ?? null) instanceof StreamWrapper;

    if ($handle !== false) {
        fclose($handle);
    }

    // A process PHPUnit isolates a test in (MainFileTest) has the variables, not the wrapper.
    if ($wrapped) {
        StreamWrapper::disable();
    }
}

require_once dirname(__DIR__).'/vendor/autoload.php';

// A file PHP has already included cannot be replaced: loading its mutant would die of the redeclaration, which Pest
// counts as a caught mutant.
if ($mutating && ! in_array(realpath((string) getenv('PEST_MUTATION_TESTING')), get_included_files(), true)) {
    require (string) getenv('PEST_MUTATION_FILE');
}

if (! class_exists('WP_Block_Type_Registry')) {
    /** Double of WordPress' block type registry: the names registered, and nothing else. */
    final class WP_Block_Type_Registry
    {
        private static ?self $instance = null;

        /** @var array<string, true> */
        private array $names = [];

        public static function get_instance(): self
        {
            return self::$instance ??= new self;
        }

        public function register(string $name): void
        {
            $this->names[$name] = true;
        }

        public function is_registered(string $name): bool
        {
            return isset($this->names[$name]);
        }

        /** Forgets every block type: each test registers its own. */
        public function reset(): void
        {
            $this->names = [];
        }
    }
}
