<?php

declare(strict_types=1);

use Pollora\Harness\Profile;
use Pollora\Harness\Rector\Preset;

/*
 * The harness preset, with the rules of the core profile: the preset adds Rector's Laravel sets to every other profile
 * whenever their classes load, and rector/rector 2.9.6 ships them. They stop on a Laravel-free plugin ("Class
 * Illuminate\Database\Eloquent\Model was not found") and analyse nothing. Back to Profile::WpPlugin once the harness
 * leaves them to the profiles that use Laravel.
 */
return Preset::configure(__DIR__, Profile::Core)
    ->withSkip([
        // Each skip says why, like the framework's rector.php.
    ]);
