<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_php_runtime_is_at_least_85(): void
    {
        $this->assertGreaterThanOrEqual(80500, PHP_VERSION_ID);
    }
}
