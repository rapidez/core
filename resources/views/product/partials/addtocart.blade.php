<add-to-cart
    v-bind:default-qty="{{ $product->stock->min_sale_qty > $product->stock->qty_increments ? $product->stock->min_sale_qty : $product->stock->qty_increments }}"
    url-params
    v-slot="addToCart"
>
    <form v-on:submit.prevent="addToCart.add" class="flex flex-col gap-5">
        <h1 class="text-3xl font-bold" itemprop="name">{!! $product->name !!}</h1>
        @if (!$product->stock->is_in_stock && $product->stock->backorders === Rapidez\Core\Enums\Backorders::No->value)
            <p class="text-red-600">@lang('Sorry! This product is currently out of stock.')</p>
        @else
            @include('rapidez::product.partials.super-attributes')
            @include('rapidez::product.partials.options')

            @includeWhen($product->tierPrices->count(), 'rapidez::product.partials.tier-prices')

            @if ($product->qty <= 0 && $product->stock->backorders === Rapidez\Core\Enums\Backorders::Notify->value)
                <div class="flex gap-2">
                    <x-heroicon-o-exclamation-circle class="mt-px w-5" />
                    <span>@lang('This product will be backordered')</span>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <div>
                    <div data-testid="price" class="text-2xl font-bold" v-txt="price(taxPrice(addToCart.specialPrice || addToCart.price, addToCart.simpleProduct.tax_rate, showTax))">
                        {{ price($product->special_price ?: $product->price) }}
                    </div>
                    <div data-testid="oldprice" class="text-lg text-muted line-through" v-if="addToCart.specialPrice" v-txt="price(taxPrice(addToCart.price, addToCart.simpleProduct.tax_rate, showTax))">
                        {{ $product->special_price ? price($product->price) : '' }}
                    </div>
                </div>

                <x-rapidez::quantity
                    v-model.number="addToCart.qty"
                    ::min="{{ $product->stock->min_sale_qty }}"
                    ::step="{{ $product->stock->qty_increments }}"
                    ::max="{{ $product->stock->max_sale_qty ?: 'null' }}"
                />

                <x-rapidez::button.cart/>

                @if (App::providerIsLoaded('Rapidez\Wishlist\WishlistServiceProvider'))
                    @include('rapidez::wishlist.button')
                @endif
            </div>
        @endif
    </form>
</add-to-cart>
