<?php

namespace Rapidez\Core\Http\Controllers;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Rapidez\Core\Enums\Visibility;
use Rapidez\Core\Events\ProductViewEvent;
use Rapidez\Core\Facades\Rapidez;
use TorMorten\Eventy\Facades\Eventy;

class ProductController
{
    public function show(int $productId)
    {
        $productModel = config('rapidez.models.product');

        /** @var \Rapidez\Core\Models\Product $product */
        $product = $productModel::query()
            ->withEventyGlobalScopes('productpage.scopes')
            ->with(['tierPrices'])
            ->whereInAttribute('visibility', [
                Visibility::Catalog->value,
                Visibility::Both->value,
            ])
            ->findOrFail($productId);

        $attributes = [
            'entity_id',
            'name',
            'sku',
            'super_attributes',
            'children',
            'options',
            'price',
            'special_price',
            'price_incl_tax',
            'price_excl_tax',
            'special_price_incl_tax',
            'special_price_excl_tax',
            'prices',
            'images',
            'media',
            'url',
            'stock',
            'review_summary',
            'tier_prices',

            ...$product->superAttributeCodes,
        ];

        $attributes = Eventy::filter('productpage.frontend.attributes', $attributes);
        // Any attributes added to $attributes that have a get mutator should be appended to the model, and any attributes that are relations should be loaded.
        // Otherwise they won't be included in the $data array and thus not available on the frontend.
        $appends = array_filter($attributes, fn ($key) => $product->hasAnyGetMutator($key));
        $relations = array_filter(
            array_map(fn ($key) => Str::camel($key), $attributes),
            fn ($key) => $product->isRelation($key)
        );
        $data = Arr::only($product->append($appends)->loadMissing($relations)->toArray(), $attributes);

        $queryOptions = request()->query;
        $selectedOptions = [];

        foreach ($product->superAttributes ?: [] as $superAttribute) {
            // Make sure we only check for query options that exist
            if ($queryOptions->has($superAttribute->attribute_code)) {
                $selectedOptions[$superAttribute->attribute_code] = $queryOptions->get($superAttribute->attribute_code);
            }
        }

        // Find the first child that matches the given product options
        $selectedChild = $product->children->firstWhere(fn ($child) => count($selectedOptions) && collect($selectedOptions)->every(fn ($value, $code) => $child->getCustomAttribute($code)->value == $value)
        ) ?? $product;

        if (Rapidez::config('reports/options/enabled') && Rapidez::config('reports/options/product_view_enabled')) {
            View::composer('rapidez::layouts.app', fn ($view) => $view->getFactory()->startPush('foot', view('rapidez::product.partials.track', ['id' => $product->entity_id])));
        }

        config(['frontend.product' => $data]);

        $response = response()->view('rapidez::product.overview', compact('product', 'selectedChild'));

        // Make sure product pages with customer
        // group prices do not get cached.
        if (auth('magento-customer')->user()) {
            Eventy::filter('uncacheable.response', $response);
        }

        return $response
            ->setEtag(md5($response->getContent() ?? ''))
            ->setLastModified($product->updated_at);
    }

    public function track(int $productId)
    {
        $productModel = config('rapidez.models.product');

        /** @var \Rapidez\Core\Models\Product $product */
        $product = $productModel::withOnly([])->findOrFail($productId);

        ProductViewEvent::dispatch($product);
    }
}
