<?php

namespace Rapidez\Core\Models\Traits\Product;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Rapidez\Core\Enums\Visibility;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\Models\Category;
use Rapidez\Core\Models\CategoryProduct;
use Rapidez\Core\Models\EavAttribute;
use Rapidez\Core\Models\SuperAttribute;
use Rapidez\Core\Models\Traits\Searchable as ParentSearchable;
use TorMorten\Eventy\Facades\Eventy;

trait Searchable
{
    use ParentSearchable;

    /**
     * {@inheritdoc}
     */
    protected function makeAllSearchableUsing(Builder $query)
    {
        return $query
            ->with(['reviewSummary', 'children'])
            ->whereInAttribute('visibility', [
                Visibility::Catalog->value,
                Visibility::Search->value,
                Visibility::Both->value,
            ])
            ->when(
                ! Rapidez::config('cataloginventory/options/show_out_of_stock', 0),
                fn (Builder $q) => $q
                    ->whereHas(
                        'stock',
                        fn (Builder $q) => $q
                            ->where('is_in_stock', 1)
                    )
            )
            ->withEventyGlobalScopes('index.' . static::getModelName() . '.scopes');
    }

    /**
     * {@inheritdoc}
     */
    public function toSearchableArray(): array
    {
        $indexableAttributeCodes = EavAttribute::getCachedIndexable()
            ->pluck($this->getCustomAttributeCode())
            ->toArray();

        $resultAttributes = config('rapidez.searchkit.result_attributes');

        // Attributes prefixed with `children.*.` define which (optionally nested, e.g.
        // `stock.is_in_stock`) attributes are kept on each child, instead of every
        // attribute of the parent being exposed on them as well.
        $childAttributePaths = collect($resultAttributes)
            ->filter(fn (string $code) => str_starts_with($code, 'children.*.'))
            ->map(fn (string $code) => Str::after($code, 'children.*.'))
            ->values()
            ->toArray();

        $childAttributeCodes = collect($childAttributePaths)
            ->map(fn (string $path) => Str::before($path, '.'))
            ->unique()
            ->values()
            ->toArray();

        $resultAttributes = collect($resultAttributes)
            ->reject(fn (string $code) => str_starts_with($code, 'children.*.'))
            ->values()
            ->toArray();

        $attributeCodes = [
            'entity_id',
            'sku',
            'has_options',
            'children',
            'prices',
            'url',
            'images',
            'category_ids',
            ...$indexableAttributeCodes,
            ...$this->superAttributeCodes,
            ...$resultAttributes,
        ];

        $wildcardAttributeCodes = collect($attributeCodes)
            ->filter(fn (string $code) => str_contains($code, '*'))
            ->map(fn ($code) => '/' . str_replace('*', '.+?', $code) . '/')
            ->toArray();

        if ($this->relationLoaded('children') && $this->children->count()) {
            // Restricting the visible attributes on the children avoids computing
            // relations and appends we don't index. Eloquent doesn't support
            // wildcards there, so don't restrict them when one is used.
            if (! $childAttributeCodes) {
                $this->children->each->mergeVisible($attributeCodes);
            } elseif (! collect($childAttributeCodes)->contains(fn (string $code) => str_contains($code, '*'))) {
                $this->children->each->mergeVisible($childAttributeCodes);
            }
        }

        $data = array_filter($this->toArray(), function (string $attributeName) use ($attributeCodes, $wildcardAttributeCodes) {
            if (in_array($attributeName, $attributeCodes)) {
                return true;
            }

            return Arr::some($wildcardAttributeCodes, fn (string $regex) => preg_match($regex, $attributeName));
        }, ARRAY_FILTER_USE_KEY);

        // `mergeVisible` only restricts relations/appends; custom EAV attributes are always
        // added by `HasToArrayData`, so explicitly strip those back down on the children too.
        if ($childAttributePaths && ! empty($data['children'])) {
            $data['children'] = collect($data['children'])
                ->map(fn (array $child) => static::onlyPaths($child, $childAttributePaths))
                ->all();
        }

        $data['store'] = config('rapidez.store');
        $data['prices'] = (object) Arr::keyBy($data['prices'], 'customer_group_id');

        $data = $this->withCategories($data);
        $data['positions'] = $this->getPositions();
        $data['popularity'] = $this->getPopularity();

        return Eventy::filter('index.' . static::getModelName() . '.data', $data, $this);
    }

    /**
     * Recursively keep only the given dot-notated paths (e.g. `stock.is_in_stock`)
     * of an array. Path segments may contain wildcards (e.g. `stock.*` or `super_*`)
     * and a broader path wins over a narrower one, just like `_source` filtering.
     */
    protected static function onlyPaths(array $data, array $paths): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $nestedPaths = [];

            foreach ($paths as $path) {
                if (! Str::is(Str::before($path, '.'), (string) $key)) {
                    continue;
                }

                if (! str_contains($path, '.')) {
                    $result[$key] = $value;

                    continue 2;
                }

                $nestedPaths[] = Str::after($path, '.');
            }

            if ($nestedPaths && is_array($value)) {
                $result[$key] = static::onlyPaths($value, $nestedPaths);
            }
        }

        return $result;
    }

    public function getPopularity(): int
    {
        $popularityList = Cache::driver('array')->rememberForever('product-popularity-' . config('rapidez.store'), function () {
            $views = config('rapidez.models.product_view')::query()
                ->groupBy('product_id')
                ->selectRaw('COUNT(*) as views')
                ->addSelect('product_id')
                ->pluck('views', 'product_id');

            // Create sorted list of products ordered by popularity
            $popularityOrder = $views->sort()->keys();

            // Swap keys and values to get a list of popularity keyed by product
            return $popularityOrder->flip();
        });

        return $popularityList[$this->entity_id] ?? 0;
    }

    public function getPositions(): Collection
    {
        $maxPositions = Cache::driver('array')->rememberForever('max-positions-' . config('rapidez.store'), fn () => CategoryProduct::query()
            ->selectRaw('GREATEST(MAX(position), 0) as position')
            ->addSelect('category_id')
            ->groupBy('category_id')
            ->pluck('position', 'category_id')
        );

        return $this->categoryProducts
            ->pluck('position', 'category_id')
            // Turn all positions positive
            ->mapWithKeys(fn ($position, $category_id) => [$category_id => $maxPositions[$category_id] - $position]);
    }

    /**
     * Add the category paths
     */
    public function withCategories(array $data): array
    {
        $categories = Cache::driver('array')->rememberForever('category-paths-' . config('rapidez.store'), function () {
            return Category::all()->mapWithKeys(fn ($category) => [$category->entity_id => (object) [
                'path' => $category->path,
                'name' => $category->name,
            ]]);
        });

        foreach ($this->category_ids as $category_id) {
            $category = $categories[$category_id] ?? null;
            if (! $category) {
                continue;
            }

            $path = array_slice(explode('/', $category->path), 2);
            $level = count($path);

            if ($level < 1) {
                continue;
            }

            for ($i = 1; $i <= $level; $i++) {
                $pathCategories = collect($path)
                    ->take($i)
                    ->map(fn ($id) => $categories[(int) $id]->name ?? null)
                    ->whereNotNull()
                    ->map(fn ($name) => trim($name))
                    ->join(' > ');

                if ($pathCategories === '') {
                    continue;
                }

                $data['category_lvl' . $i][] = $pathCategories;
            }
        }

        foreach ($data as $key => &$value) {
            if (str_starts_with($key, 'category_lvl')) {
                $value = array_values(array_unique($value));
            }
        }

        return $data;
    }

    protected static function indexMapping(): array
    {
        $attributeModel = config('rapidez.models.attribute');

        $attributeTypeMapping = collect(
            $attributeModel::getCachedWhere(function ($attribute) {
                if (in_array($attribute['code'], ['msrp_display_actual_price_type', 'price_view', 'shipment_type', 'status'])) {
                    return false;
                }

                if (in_array($attribute['type'], ['varchar', 'text', 'gallery', 'static'])) {
                    // Types best left up to ES to interpret the type.
                    return false;
                }

                if (! empty($attribute['source_model'])) {
                    // Due to the source model value can be mapped to any type, best to let ES interpret them.
                    return false;
                }

                if ($attribute['input'] === 'select' || $attribute['input'] === 'multiselect') {
                    // Select means that while the type may be an int, the data won't be an int.
                    return false;
                }

                if ($attribute['listing'] || $attribute['filter'] || $attribute['search'] || $attribute['sorting']) {
                    return true;
                }

                $alwaysInFlat = array_merge(['sku'], Eventy::filter('index.' . static::getModelName() . '.attributes', []));
                if (in_array($attribute['code'], $alwaysInFlat)) {
                    return true;
                }

                return false;
            })
        )
            ->pluck('type', 'code')
            ->map(function ($type) {
                return array_filter([
                    'type' => match ($type) {
                        'int'      => 'integer',
                        'decimal'  => 'double',
                        'datetime' => 'date',
                        default    => null
                    },
                    'format' => match ($type) {
                        'datetime' => 'yyyy-MM-dd HH:mm:ss||yyyy-MM-dd||strict_date_optional_time||epoch_millis',
                        default    => null
                    },
                ]);
            })
            ->whereNotNull('type');

        $superAttributeTypeMapping = SuperAttribute::all()
            ->pluck('attribute_code')
            ->unique()
            ->mapWithKeys(fn ($attribute) => [
                "super_{$attribute}_values" => [
                    'type' => 'flattened',
                ],
            ]);

        return [
            'properties' => [
                ...$attributeTypeMapping,
                ...$superAttributeTypeMapping,
                'super_attributes' => [
                    'type' => 'flattened',
                ],
                'prices.*.min_price' => [
                    'type' => 'double',
                ],
                'children' => [
                    'type' => 'flattened',
                ],
                'positions' => [
                    'type' => 'flattened',
                ],
            ],
        ];
    }

    public static function synonymFields(): array
    {
        return ['name', 'short_description', 'description'];
    }
}
