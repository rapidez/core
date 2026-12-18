<?php

namespace Rapidez\Core\Models\Collections;

use Illuminate\Database\Eloquent\Collection;

class ProductPriceCollection extends Collection
{
    public function toArray()
    {
        return $this->toBase()->keyBy('customer_group_id')->toArray();
    }

    public function jsonSerialize(): array
    {
        return $this->toBase()->keyBy('customer_group_id')->jsonSerialize();
    }
}
