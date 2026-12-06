<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LicenseCategories;
use PHPUnit\Framework\TestCase;

class LicenseCategoriesTest extends TestCase
{
    public function test_hierarchy(): void
    {
        $this->assertTrue(LicenseCategories::covers(['CE'], 'C'));
        $this->assertTrue(LicenseCategories::covers(['CE'], 'B'));
        $this->assertTrue(LicenseCategories::covers(['C'], 'C1'));
        $this->assertFalse(LicenseCategories::covers(['C'], 'CE'));
        $this->assertFalse(LicenseCategories::covers(['B'], 'C1'));
        $this->assertFalse(LicenseCategories::covers(['D'], 'C'));
        $this->assertTrue(LicenseCategories::covers(['A'], 'A1'));
        $this->assertTrue(LicenseCategories::covers([], null));
    }
}
