<?php

namespace Rapidez\Core\Listeners;

use Illuminate\Support\Facades\Cache;
use Rapidez\Core\Events\IndexStoreAfterEvent;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\Models\Product;

class WarmProductMappings
{
    public function handle(IndexStoreAfterEvent $event)
    {
        Rapidez::setStore($event->store);

        $index = (new Product)->searchableAs();
        $oldMapping = Cache::get('elastic_mappings_' . $index);
        Cache::forget('elastic_mappings_' . $index);
        $newMapping = Product::getIndexedMapping();

        if ($oldMapping !== null && $oldMapping != $newMapping) {
            Cache::forget('cachekey');
        }
    }
}
