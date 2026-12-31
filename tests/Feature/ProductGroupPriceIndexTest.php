<?php

namespace Rapidez\Core\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Listeners\HideGroupPrices;
use Rapidez\Core\Models\Customer;
use Rapidez\Core\Tests\TestCase;

class ProductGroupPriceIndexTest extends TestCase
{
    #[Test]
    public function the_index_has_all_group_prices_by_default()
    {
        $product = $this->indexedProduct();

        $this->assertEquals([0, 1, 2, 3], array_keys($product['prices']));
        $this->assertArrayNotHasKey('encrypted', $product);
    }

    #[Test]
    public function customers_only_get_their_own_group_prices_when_hidden()
    {
        config()->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        config()->set('rapidez.system.hide_group_prices', true);
        config()->set('rapidez.system.proxy_customer_search', true);
        HideGroupPrices::register();

        $product = $this->indexedProduct();

        $this->assertEquals([0], array_keys($product['prices']));
        $this->assertEquals([0], array_keys($product['children'][33]['prices']));

        Http::fake(['*/_msearch' => Http::response(['responses' => [['hits' => ['hits' => [['_source' => $product]]]]]])]);

        $product = $this->searchAsCustomer()->assertOk()->json('responses.0.hits.hits.0._source');

        $this->assertEquals([0, 2], array_column($product['prices'], 'customer_group_id'));
        $this->assertEquals([0, 2], array_column($product['children'][33]['prices'], 'customer_group_id'));
        $this->assertArrayNotHasKey('encrypted', $product);
    }

    #[Test]
    public function the_search_proxy_is_disabled_by_default()
    {
        $this->postJson('api/search/_msearch')->assertNotFound();
        $this->searchAsCustomer()->assertNotFound();
    }

    #[Test]
    public function guests_can_search_through_the_proxy_without_customers()
    {
        config()->set('rapidez.system.proxy_guest_search', true);

        Http::fake(['*/_msearch' => Http::response(['responses' => [['hits' => ['hits' => [['_source' => ['name' => 'Bag', 'encrypted' => ['prices' => 'secret']]]]]]]])]);

        $this->postJson('api/search/_msearch')->assertOk()->assertJsonPath('responses.0.hits.hits.0._source', ['name' => 'Bag']);
        $this->searchAsCustomer()->assertNotFound();
    }

    protected function indexedProduct(): array
    {
        $model = config('rapidez.models.product');
        $product = $model::where(fn ($query) => $model::makeAllSearchableUsing($query))->findOrFail(45);

        return json_decode(json_encode($product->toSearchableArray()), true);
    }

    protected function searchAsCustomer()
    {
        return $this
            ->actingAs((new Customer)->forceFill(['entity_id' => 1, 'group_id' => 2]), 'magento-customer')
            ->postJson('api/search/_msearch');
    }
}
