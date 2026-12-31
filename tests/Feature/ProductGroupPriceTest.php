<?php

namespace Rapidez\Core\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Models\Customer;
use Rapidez\Core\Models\Product;
use Rapidez\Core\Tests\TestCase;

class ProductGroupPriceTest extends TestCase
{
    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function the_prices_endpoint_does_not_exist_by_default()
    {
        $this->actingAsGroup(2)->getJson('api/product/10/prices')->assertNotFound();
    }

    #[Test]
    public function the_prices_endpoint_only_returns_the_prices_of_the_own_group()
    {
        config()->set('rapidez.system.hide_group_prices', true);

        $this->createTierPrices();

        $prices = $this->actingAsGroup(2)->getJson('api/product/10/prices')->assertOk()->json('10');

        $this->assertEquals([0, 2], array_keys($prices['prices']));
        $this->assertEqualsCanonicalizing([20, 19], array_map(fn ($tierPrice) => (int) $tierPrice['value'], $prices['tier_prices']));
    }

    #[Test]
    public function guests_can_not_use_the_prices_endpoint()
    {
        config()->set('rapidez.system.hide_group_prices', true);

        $this->getJson('api/product/10/prices')->assertUnauthorized();
    }

    #[Test]
    public function the_product_page_has_all_group_prices_by_default()
    {
        $this->createTierPrices();

        $product = $this->productFromPage();

        $this->assertGreaterThan(1, count($product['prices']));
        $this->assertCount(3, $product['tier_prices']);
        $this->assertNull(config('frontend.hide_group_prices'));
    }

    #[Test]
    public function the_product_page_only_has_the_guest_prices_when_hidden()
    {
        config()->set('rapidez.system.hide_group_prices', true);

        $this->createTierPrices();

        $product = $this->actingAsGroup(2)->productFromPage();

        $this->assertEquals([0], array_keys($product['prices']));
        $this->assertEquals(24, $product['special_price']);
        $this->assertCount(1, $product['tier_prices']);
        $this->assertTrue(config('frontend.hide_group_prices'));
    }

    #[Test]
    public function the_order_endpoint_has_all_group_prices_by_default()
    {
        $this->assertGreaterThan(2, count($this->productFromOrder()['prices']));
    }

    #[Test]
    public function the_order_endpoint_only_has_the_prices_of_the_own_group_when_hidden()
    {
        config()->set('rapidez.system.hide_group_prices', true);

        $product = $this->actingAsGroup(2)->productFromOrder();

        $this->assertEqualsCanonicalizing([0, 2], array_column($product['prices'], 'customer_group_id'));
    }

    #[Test]
    public function the_order_endpoint_only_has_the_guest_prices_for_guests_when_hidden()
    {
        config()->set('rapidez.system.hide_group_prices', true);

        $product = $this->productFromOrder();

        $this->assertEquals([0], array_column($product['prices'], 'customer_group_id'));
    }

    protected function createTierPrices(): void
    {
        $product = Product::find(10);
        $product->tierPrices()->create(['qty' => 5, 'value' => 20, 'website_id' => 1, 'all_groups' => 1, 'customer_group_id' => 0]);
        $product->tierPrices()->create(['qty' => 5, 'value' => 19, 'website_id' => 1, 'all_groups' => 0, 'customer_group_id' => 2]);
        $product->tierPrices()->create(['qty' => 5, 'value' => 18, 'website_id' => 1, 'all_groups' => 0, 'customer_group_id' => 3]);
    }

    protected function productFromPage(): array
    {
        config()->set('app.key', 'base64:' . base64_encode(random_bytes(32)));

        $this->withoutVite()->get('catalog/product/view/id/10')->assertOk();
        Cache::driver('rapidez:multi')->tags('config')->flush();

        return config('frontend.product');
    }

    protected function productFromOrder(): array
    {
        DB::table('quote_id_mask')->insert(['quote_id' => 1, 'masked_id' => 'test-mask']);

        return $this->withToken('test-mask')->getJson('api/order')->assertOk()->json('sales_order_items.0.product');
    }

    protected function actingAsGroup(int $groupId): static
    {
        return $this->actingAs((new Customer)->forceFill(['entity_id' => 1, 'group_id' => $groupId]), 'magento-customer');
    }
}
