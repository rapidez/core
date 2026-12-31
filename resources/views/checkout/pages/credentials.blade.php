@extends('rapidez::layouts.app')

@section('title', __('Checkout'))

@section('robots', 'NOINDEX,NOFOLLOW')

@section('content')
    <div class="container">
        @include('rapidez::checkout.partials.progressbar')
        <div v-if="hasCart" v-cloak>
            <div class="flex gap-14 max-xl:flex-col">
                <div class="w-full rounded-sm bg p-4 xl:p-8 xl:w-3/4">
                    <form
                        v-on:submit.prevent="(e) => {
                            window.app.config.globalProperties.submitPartials(e.target?.form ?? e.target, !cart?.value?.shipping_addresses?.[0]?.selected_shipping_method)
                                .then((result) =>
                                    window.$emit('checkout-credentials-saved')
                                    && window.Turbo.visit(url('{{ route('checkout', ['step' => 'payment']) }}'))
                                ).catch(() => {});
                        }"
                        class="flex flex-col gap-5"
                    >
                        <template v-if="!cart.value.is_virtual">
                            <h2 class="text-xl font-bold">@lang('Shipping address')</h2>
                            @include('rapidez::checkout.steps.shipping-address')
                        </template>

                        <h2 class="text-xl font-bold">@lang('Billing address')</h2>
                        @include('rapidez::checkout.steps.billing-address')

                        <template v-if="!cart.value.is_virtual">
                            <h2 class="text-xl font-bold">@lang('Shipping method')</h2>
                            @include('rapidez::checkout.steps.shipping-method')
                        </template>

                        <x-rapidez::button.conversion type="submit" data-testid="continue" class="self-start" loader v-on:mousedown.prevent="{{-- Do not remove, this prevents requiring double click for the submit action (#1370) --}}">
                            @lang('Next')
                        </x-rapidez::button.conversion>
                    </form>
                </div>
                <div class="w-full xl:w-1/4">
                    @include('rapidez::checkout.partials.sidebar')
                </div>
            </div>
        </div>
    </div>
@endsection
