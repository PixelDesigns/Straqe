<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use ReflectionObject;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * PHPUnit keeps every test until the end. What a test puts on $this
     * holds its whole application: hundreds of them would fill the memory.
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ((new ReflectionObject($this))->getProperties() as $property) {
            if (! $property->isDefault()) {
                unset($this->{$property->getName()});
            }
        }
    }
}
