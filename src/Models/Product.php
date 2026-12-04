<?php

namespace Rapidez\Core\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Rapidez\Core\Enums\EntityType;
use Rapidez\Core\Enums\ReviewEntityType;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\Models\Scopes\Product\EnabledScope;
use Rapidez\Core\Models\Scopes\Product\ForCurrentWebsiteScope;
use Rapidez\Core\Models\Scopes\Product\SupportedScope;
use Rapidez\Core\Models\Traits\HasAlternatesThroughRewrites;
use Rapidez\Core\Models\Traits\HasCustomAttributes;
use Rapidez\Core\Models\Traits\Product\HasProductLinks;
use Rapidez\Core\Models\Traits\Product\HasSuperAttributes;
use Rapidez\Core\Models\Traits\Product\Searchable;

class Product extends Model
{
    use HasAlternatesThroughRewrites;
    use HasCustomAttributes;
    use HasProductLinks;
    use HasSuperAttributes;
    use Searchable;

    protected $table = 'catalog_product_entity';
    protected $primaryKey = 'entity_id';
    protected $entityTypeId = EntityType::Product->value;

    protected $with = [
        'stock',
        'superAttributes',
        'categoryProducts.category',
        'children',
        'options',
        'gallery',
        'prices',
        'reviewSummary',
    ];

    protected $appends = [
        'media',
        'price',
        'special_price',
        'price_incl_tax',
        'price_excl_tax',
        'special_price_incl_tax',
        'special_price_excl_tax',
        'url',
        'category_ids',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(EnabledScope::class);
        static::addGlobalScope(SupportedScope::class);
        static::addGlobalScope(ForCurrentWebsiteScope::class);
        static::withCustomAttributes();
    }

    protected function modifyRelation(HasMany $relation): HasMany
    {
        return $relation->leftJoin('catalog_eav_attribute', 'catalog_eav_attribute.attribute_id', '=', $relation->qualifyColumn('attribute_id'));
    }

    protected static function getEntityType(): string
    {
        return 'product';
    }

    public function only($attributes)
    {
        $data = parent::only($attributes);

        if (array_key_exists('children', $data)) {
            $data['children'] = $data['children']->map(fn ($child) => $child->only($attributes));
        }

        return $data;
    }

    public function gallery(): BelongsToMany
    {
        return $this->belongsToMany(
            config('rapidez.models.product_image'),
            'catalog_product_entity_media_gallery_value_to_entity',
            'entity_id',
            'value_id',
        );
    }

    protected function media(): Attribute
    {
        return Attribute::get(
            fn (): array => $this->gallery->sortBy('productImageValue.position')->map(function (ProductImage $value) {
                return [
                    'media_type' => $value->media_type,
                    'image'      => $value->value,
                    'video_url'  => isset($value->video) ? Str::embedUrl($value->video->url) : null, // @phpstan-ignore-line
                ];
            })->values()->toArray()
        );
    }

    protected function images(): Attribute
    {
        return Attribute::get(
            fn (): array => $this->gallery->sortBy('productImageValue.position')->pluck('value')->toArray()
        )->shouldCache();
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(
            config('rapidez.models.product'),
            'catalog_product_relation',
            'child_id', 'parent_id',
        )->afterQuery(fn ($results) => $results->keyBy('entity_id'));
    }

    public function children(): BelongsToMany
    {
        return $this
            ->belongsToMany(
                config('rapidez.models.product'),
                'catalog_product_relation',
                'parent_id', 'child_id'
            )
            // Remove most relations from children
            ->withOnly([
                'stock',
                'gallery',
                'prices',
            ])
            ->afterQuery(function ($results) {
                // Remove expensive appends from children
                return $results->keyBy('entity_id')->removeAppends(['category_ids']);
            })
            ->withEventyGlobalScopes('product.child.scopes');
    }

    public function categoryProducts(): HasMany
    {
        return $this
            ->hasMany(
                config('rapidez.models.category_product'),
                'product_id',
            )
            ->whereHas('category');
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(
            config('rapidez.models.product_stock'),
            'entity_id',
            'product_id',
        );
    }

    public function options(): HasMany
    {
        return $this->hasMany(
            config('rapidez.models.product_option'),
            'product_id',
        );
    }

    public function reviewSummary(): HasOne
    {
        return $this->hasOne(
            config('rapidez.models.review_summary', ReviewSummary::class),
            'entity_pk_value'
        );
    }

    public function reviews(): BelongsToMany
    {
        return $this->belongsToMany(
            config('rapidez.models.review', Review::class), 'review',
            'entity_pk_value', 'review_id',
            'entity_id', 'review_id',
        )->where('review.entity_id', ReviewEntityType::Product->value);
    }

    public function views(): HasMany
    {
        return $this->hasMany(
            config('rapidez.models.product_view'),
            'product_id',
        );
    }

    public function tierPrices(): HasMany
    {
        return $this->hasMany(
            config('rapidez.models.product_tier_price', ProductTierPrice::class),
            'entity_id',
            'entity_id'
        )->whereIn('website_id', [0, config('rapidez.website')]);
    }

    public function fixedProductTaxes(): HasMany
    {
        return $this->hasMany(
            config('rapidez.models.weee_tax', WeeeTax::class),
            'entity_id',
            'entity_id',
        );
    }

    public function getUnitPrice(int $quantity = 1, int $customerGroup = 0)
    {
        $tierPrice = $this->tierPrices()
            ->where(function ($query) use ($customerGroup) {
                $query->where('customer_group_id', $customerGroup)
                    ->orWhere('all_groups', '1');
            })
            ->where('qty', '<=', $quantity)
            ->orderBy('value')
            ->first()?->value ?? null;
        // NOTE: We always need the option with the lowest matching value, *not* the one with the highest matching qty!
        // It wouldn't make sense to select a tier with a higher qty if the price is higher.

        $prices = Arr::whereNotNull([$tierPrice, $this->price, $this->specialPrice]);

        return $prices ? min($prices) : null;
    }

    public function getPrice(int $quantity = 1, int $customerGroup = 0)
    {
        return $this->getUnitPrice($quantity, $customerGroup) * $quantity;
    }

    private function getImageFrom(?string $image): ?string
    {
        return $image !== 'no_selection' ? $image : null;
    }

    protected function image(): Attribute
    {
        return Attribute::get($this->getImageFrom(...));
    }

    protected function smallImage(): Attribute
    {
        return Attribute::get($this->getImageFrom(...));
    }

    protected function thumbnail(): Attribute
    {
        return Attribute::get($this->getImageFrom(...));
    }

    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn (): string => '/' . ($this->url_key ? $this->url_key . Rapidez::config('catalog/seo/product_url_suffix') : 'catalog/product/view/id/' . $this->entity_id)
        );
    }

    // Keep in mind this is the base price and
    // the price could be something else
    // based on the customer group
    // or by any tier pricing.
    protected function price(): Attribute
    {
        return Attribute::get(function (?AttributeDecimal $value) {
            /** @var ?AttributeDecimal $value */
            $value ??= $this->getCustomAttribute('price');

            $customerGroupId = auth('magento-customer')
                ->user()
                ?->group_id ?: 0;

            $price = $this
                ->prices
                ->firstWhere('customer_group_id', $customerGroupId);

            if ($price === null) {
                return $value?->value;
            }

            return $price->price ?: $price->min_price;
        })->shouldCache();
    }

    // We're not applying the customer group here so
    // all the prices for customer groups are
    // returned for the indexer, and cached pages.
    public function prices(): HasMany
    {
        return $this
            ->hasMany(
                config('rapidez.models.product_price', ProductPrice::class),
                'entity_id',
                'entity_id'
            );
    }

    protected function specialPrice(): Attribute
    {
        return Attribute::get(function (): ?float {
            $customerGroupId = auth('magento-customer')
                ->user()
                ?->group_id ?: 0;

            // We're using the price index table that
            // handles the special from/to dates.
            $specialPrice = $this
                ->prices
                ->firstWhere('customer_group_id', $customerGroupId)
                ?->min_price;

            if ($specialPrice === null) {
                return null;
            }

            return $specialPrice < $this->price ? $specialPrice : null;
        })->shouldCache();
    }

    protected function taxRate(): Attribute
    {
        return Attribute::get(function (): float {
            $taxClassId = $this->getCustomAttribute('tax_class_id')?->rawValue;

            return config('rapidez.models.tax_calculation', TaxCalculation::class)::getCachedRates()[$taxClassId] ?? 0;
        })->shouldCache();
    }

    protected function priceInclTax(): Attribute
    {
        return Attribute::get(fn (): ?float => $this->inclTax($this->price))->shouldCache();
    }

    protected function priceExclTax(): Attribute
    {
        return Attribute::get(fn (): ?float => $this->exclTax($this->price))->shouldCache();
    }

    protected function specialPriceInclTax(): Attribute
    {
        return Attribute::get(fn (): ?float => $this->inclTax($this->special_price))->shouldCache();
    }

    protected function specialPriceExclTax(): Attribute
    {
        return Attribute::get(fn (): ?float => $this->exclTax($this->special_price))->shouldCache();
    }

    protected function inclTax(?float $price): ?float
    {
        if ($price === null || Rapidez::config('tax/calculation/price_includes_tax')) {
            return $price;
        }

        return round($price * (1 + $this->tax_rate / 100), 2);
    }

    protected function exclTax(?float $price): ?float
    {
        if ($price === null || ! Rapidez::config('tax/calculation/price_includes_tax')) {
            return $price;
        }

        return round($price / (1 + $this->tax_rate / 100), 2);
    }

    protected function calculatedTierPrices(): Attribute
    {
        return Attribute::get(function (): Collection {
            $tierPrices = $this->tierPrices
                ->filter(fn ($tierPrice) => $tierPrice->all_groups && $tierPrice->qty > 1)
                ->map(function ($tierPrice) {
                    if ($tierPrice->percentage_value === null) {
                        $tierPrice->percentage_value = round(100 - ($tierPrice->value * 100) / $this->price);
                        if ($tierPrice->percentage_value == 0 && $tierPrice->value < $this->price) {
                            $tierPrice->percentage_value = 1;
                        }
                    }
                    $tierPrice->value = $tierPrice->value > 0 ? $tierPrice->value * 1 : $this->price - ($this->price * $tierPrice->percentage_value) / 100;

                    return $tierPrice;
                });

            return $tierPrices->filter(fn ($tierPrice) => ! $tierPrices->contains(fn ($ref) => $ref->qty <= $tierPrice->qty && $ref->value < $tierPrice->value));
        });
    }

    protected function categoryIds(): Attribute
    {
        return Attribute::get(function (): array {
            $this->loadMissing('categoryProducts');

            return $this->categoryProducts->pluck('category_id')->all();
        });
    }

    protected function breadcrumbCategories(): Attribute
    {
        return Attribute::get(function (): Collection {
            $this->loadMissing('categoryProducts');

            $categories = $this->categoryProducts
                ->where('category_id', '!=', config('rapidez.root_category_id'))
                ->pluck('category')
                ->whereNotNull();

            $longestPath = $categories
                ->sortByDesc(fn ($category) => substr_count($category->path, '/'))
                ->first();

            return $longestPath?->parentcategories ?? collect();
        })->shouldCache();
    }
}
