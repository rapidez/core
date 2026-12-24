<?php

namespace Rapidez\Core\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Rapidez\Core\Models\Scopes\AttributeOptionsScope;
use Rapidez\Core\Models\Scopes\ForCurrentStoreWithoutLimitScope;

class AbstractAttribute extends Model
{
    protected $casts = [
        'option_values' => 'array',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('store', new ForCurrentStoreWithoutLimitScope(['attribute_id', 'entity_id']));

        static::addGlobalScope('attribute', function (Builder $builder) {
            $builder->leftJoin('eav_attribute', function (JoinClause $join) use ($builder) {
                $join->on($builder->qualifyColumn('attribute_id'), '=', 'eav_attribute.attribute_id')
                    ->when(
                        $builder->getModel()->entity_type_id,
                        fn ($query) => $query->where('entity_type_id', $builder->getModel()->entity_type_id)
                    );
            });
        });

        if (isset(static::$hasAttributeOptions)) { // @phpstan-ignore-line
            static::addGlobalScope(new AttributeOptionsScope);
        }
    }

    public function getTable()
    {
        // Overwritten to always return table, so that qualifyColumn and such work
        return $this->table;
    }

    protected function rawValue(): Attribute
    {
        return Attribute::get(function ($value) {
            $value ??= $this->getAttributeFromArray('value');
            $class = config('rapidez.attribute-models')[$this->backend_model] ?? null;

            if ($class) {
                return $class::value($value, $this);
            }

            return array_key_exists('value', $this->getCasts())
                ? $this->castAttribute('value', $value)
                : $value;
        })->shouldCache();
    }

    protected function value(): Attribute
    {
        return Attribute::get(function ($value) {
            if ($this->option_id && is_null($this->option_values)) {
                return null;
            }

            if (! $this->option_id && $this->usesOptionTable()) {
                return null;
            }

            $value = $this->option_values ?? $this->rawValue ?? $value;
            $value = collect(is_iterable($value) ? $value : Arr::wrap($value))->map(function ($val) {
                if (! is_string($val) || $this->is_html_allowed_on_front) {
                    return $val;
                }

                return e(htmlspecialchars_decode($val), false);
            })->all();

            // NOTE: doing it this way properly returns null when there are no values
            if (count($value) <= 1) {
                return Arr::first($value);
            }

            return $value;
        });
    }

    protected function usesOptionTable(): bool
    {
        return property_exists(static::class, 'hasAttributeOptions')
            && in_array($this->frontend_input, ['select', 'multiselect'])
            && in_array($this->source_model, [null, '', 'Magento\\Eav\\Model\\Entity\\Attribute\\Source\\Table']);
    }

    protected function label(): Attribute
    {
        return Attribute::get(function () {
            return is_iterable($this->value)
                ? implode(', ', iterator_to_array($this->value))
                : $this->value;
        });
    }

    public function __toString(): string
    {
        return (string) $this->label;
    }

    public function toArray()
    {
        return $this->value;
    }
}
