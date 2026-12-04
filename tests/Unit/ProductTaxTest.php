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
    public function product_has_prices_with_tax_when_prices_exclude_tax()
    {
        $product = Product::find(10);

        $this->assertEquals(21, $product->tax_rate);
        $this->assertEquals(38.72, $product->price_incl_tax);
        $this->assertEquals(32.0, $product->price_excl_tax);
        $this->assertEquals(29.04, $product->special_price_incl_tax);
        $this->assertEquals(24.0, $product->special_price_excl_tax);
    }

    #[Test]
    public function product_has_prices_without_tax_when_prices_include_tax()
    {
        config(['rapidez.magento-defaults.tax/calculation/price_includes_tax' => '1']);

        $product = Product::find(10);

        $this->assertEquals(32.0, $product->price_incl_tax);
        $this->assertEquals(26.45, $product->price_excl_tax);
        $this->assertEquals(24.0, $product->special_price_incl_tax);
        $this->assertEquals(19.83, $product->special_price_excl_tax);
    }

    #[Test]
    public function product_prices_with_tax_are_indexed()
    {
        $data = Product::find(10)->toSearchableArray();

        $this->assertEquals(38.72, $data['price_incl_tax']);
        $this->assertEquals(29.04, $data['special_price_incl_tax']);
    }
}
