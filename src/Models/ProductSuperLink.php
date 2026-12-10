<?php

namespace Rapidez\Core\Models;

use Illuminate\Database\Eloquent\Relations\Concerns\AsPivot;

class ProductSuperLink extends Model
{
    use AsPivot;

    const CREATED_AT = null;
    const UPDATED_AT = null;

    public $incrementing = false;

    protected $table = 'catalog_product_super_link';

    protected $primaryKey = 'link_id';
}
