<?php

namespace Tests\Unit;

use App\Support\Tax;
use PHPUnit\Framework\TestCase;

class TaxTest extends TestCase
{
    public function test_ten_percent_on_terminal_price(): void
    {
        $this->assertSame(12000, Tax::of(120000, '0.1000'));
        $this->assertSame(132000, Tax::inclusive(120000, '0.1000'));
    }

    public function test_fraction_of_a_yen_is_truncated(): void
    {
        $this->assertSame(3, Tax::of(39, '0.1000'));   // 3.9 -> 3
        $this->assertSame(0, Tax::of(9, '0.1000'));
    }

    public function test_rate_parsing_is_exact(): void
    {
        $this->assertSame(8, Tax::of(100, '0.08'));
        $this->assertSame(0, Tax::of(100, '0'));
    }

    public function test_invalid_rate_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Tax::of(100, '-0.1');
    }
}
