<x-rapidez::summary>
    <div>
        <dt>@lang('Subtotal')</dt>
        <dd v-if="showTax">@{{ price(cart.value.prices.subtotal_including_tax.value) }}</dd>
        <dd v-else>@{{ price(cart.value.prices.subtotal_excluding_tax.value) }}</dd>
    </div>

    <template v-if="cart.value.shipping_addresses?.length">
        <div v-for="address in cart.value.shipping_addresses">
            <template v-if="address?.selected_shipping_method">
                <dt>
                    @lang('Shipping')
                    <small class="text-muted">@{{ address.selected_shipping_method.carrier_title }} - @{{ address.selected_shipping_method.method_title }}</small>
                </dt>
                <dd v-if="showTax">@{{ price(address.selected_shipping_method.price_incl_tax.value) }}</dd>
                <dd v-else>@{{ price(address.selected_shipping_method.price_excl_tax.value) }}</dd>
            </template>
        </div>
    </template>

    <template v-if="cart.value.prices?.applied_taxes?.length">
        <div v-for="tax in cart.value.prices.applied_taxes">
            <dt>@{{ tax.label }}</dt>
            <dd>@{{ price(tax.amount.value) }}</dd>
        </div>
    </template>

    <template v-if="Object.keys(cart.value.fixedProductTaxes ?? {}).length">
        <div v-for="value, label in cart.value.fixedProductTaxes">
            <dt>@{{ label }}</dt>
            <dd>@{{ price(value) }}</dd>
        </div>
    </template>

    <div v-if="cart.value.prices?.discounts?.length">
        <dt>
            <span class="line-clamp-1" v-bind:title="cart.value.discountTotal.label">
                @lang('Discount')
                <template v-if="cart.value.discountTotal.label">(@{{ cart.value.discountTotal.label }})</template>
            </span>
        </dt>
        <dd>-@{{ price(cart.value.discountTotal[showTax ? 'including_tax' : 'excluding_tax']) }}</dd>
    </div>

    <div class="border-t pt-3 mt-3 font-bold">
        <dt>@lang('Total')</dt>
        <dd v-if="showTax">@{{ price(cart.value.prices.grand_total.value) }}</dd>
        <dd v-else>@{{ price(cart.value.prices.grand_total.value - cart.value.taxTotal) }}</dd>
    </div>
</x-rapidez::summary>

<div class="mt-5 w-full" v-bind:class="{ 'cursor-not-allowed opacity-50': !canOrder.value }">
    <x-rapidez::button.conversion
        href="{{ route('checkout') }}"
        class="w-full text-center"
        v-bind:class="{ 'pointer-events-none': !canOrder.value }"
        loader
    >
        @lang('Checkout')
    </x-rapidez::button.conversion>
</div>
