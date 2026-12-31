<?php

namespace Rapidez\Core\Http\Controllers;

use Illuminate\Http\Request;

class OrderController
{
    public function __invoke(Request $request)
    {
        abort_unless($request->bearerToken(), 401);

        $salesOrder = config('rapidez.models.sales_order')::with([
            'sales_order_addresses',
            'sales_order_items.product' => fn ($query) => $query->when(
                config('rapidez.system.hide_group_prices'),
                fn ($query) => $query->withGroupPrices([0, auth('magento-customer')->user()?->group_id ?? 0])
            ),
            'sales_order_payments',
        ])
            ->whereQuoteIdOrCustomerToken($request->bearerToken())
            ->latest()
            ->firstOrFail();

        return $salesOrder;
    }
}
