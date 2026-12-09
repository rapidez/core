<?php

namespace Rapidez\Core\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Models\Product;
use Rapidez\Core\Tests\TestCase;

class ProductTaxTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Cache::forget('tax_rates_' . config('rapidez.store'));

        config(['rapidez.magento-defaults.tax/defaults/country' => 'NL']);

        DB::table('tax_calculation_rate')->insert(['tax_calculation_rate_id' => 10, 'tax_country_id' => 'NL', 'tax_region_id' => 0, 'tax_postcode' => '*', 'code' => 'NL 21%', 'rate' => 21]);
        DB::table('tax_calculation_rule')->insert(['tax_calculation_rule_id' => 10, 'code' => 'NL', 'priority' => 0, 'position' => 0, 'calculate_subtotal' => 0]);
        DB::table('tax_calculation')->insert(['tax_calculation_rate_id' => 10, 'tax_calculation_rule_id' => 10, 'customer_tax_class_id' => 3, 'product_tax_class_id' => 2]);
    }

    #[Test]
    public function product_has_a_tax_rate()
    {
        $this->assertEquals(21, Product::find(10)->tax_rate);
    }

    #[Test]
    public function product_tax_rate_is_indexed()
    {
        $this->assertEquals(21, Product::find(10)->toSearchableArray()['tax_rate']);
    }
}
