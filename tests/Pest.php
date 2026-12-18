<?php

declare(strict_types=1);

use Brain\Monkey;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| In the unit suite, WordPress functions are stubbed with Brain Monkey and Mockery's expectations count as assertions.
| The doubles of WordPress classes live in tests/bootstrap.php, never here: Pest loads this file in every run. The
| integration suite (tests/Integration) runs against a real WordPress and does not load this file (see
| phpunit.integration.xml).
|
*/

pest()->beforeEach(function (): void {
    Monkey\setUp();
})->afterEach(function (): void {
    if ($container = Mockery::getContainer()) {
        $this->addToAssertionCount($container->mockery_getExpectationCount());
    }

    Monkey\tearDown();
})->in('Unit');
