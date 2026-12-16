<?php

namespace Rapidez\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Rapidez\Core\Facades\Rapidez;

class TaxCalculation extends Model
{
    public $timestamps = false;

    protected $table = 'tax_calculation';

    protected $primaryKey = 'tax_calculation_id';

    public function rate(): BelongsTo
    {
        return $this->belongsTo(
            config('rapidez.models.tax_calculation_rate', TaxCalculationRate::class),
            'tax_calculation_rate_id',
        );
    }

    public function scopeWhereCustomerGroup(Builder $query, int $customerGroupId): void
    {
        $query->whereIn(
            'customer_tax_class_id',
            config('rapidez.models.customer_group', CustomerGroup::class)::select('tax_class_id')->whereKey($customerGroupId),
        );
    }

    public static function getCachedRates(): array
    {
        return Cache::memo()->rememberForever('tax_rates_' . config('rapidez.store'), function () {
            return static::query()
                ->with('rate')
                ->whereCustomerGroup(0)
                ->whereHas('rate', fn (Builder $query) => $query->whereCountry(Rapidez::config('tax/defaults/country')))
                ->get()
                ->groupBy('product_tax_class_id')
                ->map(fn (Collection $calculations) => $calculations->sum('rate.rate'))
                ->all();
        });
    }
}
