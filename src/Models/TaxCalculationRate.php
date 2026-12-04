<?php

namespace Rapidez\Core\Models;

use Illuminate\Database\Eloquent\Builder;

class TaxCalculationRate extends Model
{
    public $timestamps = false;

    protected $table = 'tax_calculation_rate';

    protected $primaryKey = 'tax_calculation_rate_id';

    protected $casts = [
        'rate' => 'float',
    ];

    public function scopeWhereCountry(Builder $query, string $countryId): void
    {
        $query
            ->where('tax_country_id', $countryId)
            ->where('tax_region_id', 0)
            ->where(fn (Builder $query) => $query->whereNull('tax_postcode')->orWhereIn('tax_postcode', ['*', '']));
    }
}
