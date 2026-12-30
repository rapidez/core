<?php

namespace Rapidez\Core\Listeners;

use Illuminate\Support\Facades\Crypt;
use Rapidez\Core\Models\Customer;
use TorMorten\Eventy\Facades\Eventy;

class HideGroupPrices
{
    public static function register(): void
    {
        if (! config('rapidez.system.hide_group_prices')) {
            return;
        }

        Eventy::addFilter('index.product.data', function (array $product) {
            $items = collect($product['children'] ?? [])
                ->put($product['entity_id'], $product)
                ->map(fn (array $item) => [...$item, 'prices' => collect($item['prices'] ?? [])->keyBy('customer_group_id')]);

            $groupPrices = $items->map(fn (array $item) => $item['prices']->except(0));
            $items = $items->map(fn (array $item) => [...$item, 'prices' => (object) $item['prices']->only(0)->all()]);

            return [
                ...$items->get($product['entity_id']),
                'children'  => $items->except($product['entity_id'])->all(),
                'encrypted' => [...$product['encrypted'] ?? [], 'group_prices' => Crypt::encryptString($groupPrices->toJson())],
            ];
        }, 100);

        Eventy::addFilter('search.result', function (object $product, ?Customer $customer) {
            if (! $customer || ! isset($product->encrypted->group_prices)) {
                return $product;
            }

            collect($product->children ?? [])
                ->put($product->entity_id ?? null, $product)
                ->each(function (object $item, $productId) use ($product, $customer) {
                    if ($price = $product->encrypted->group_prices->{$productId}->{$customer->group_id} ?? null) {
                        $item->prices = (object) collect($item->prices ?? [])->put($customer->group_id, $price)->all();
                    }
                });

            return $product;
        }, 20, 2);
    }
}
