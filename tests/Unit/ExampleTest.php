<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    // 真が真であることを確かめる（Laravel が最初に作る見本のテスト）
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}
