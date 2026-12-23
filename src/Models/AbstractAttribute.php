<?php

namespace Rapidez\Core\Models;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Rapidez\Core\Models\Scopes\AttributeOptionsScope;
use Rapidez\Core\Models\Scopes\ForCurrentStoreWithoutLimitScope;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class AbstractAttribute extends Model implements Htmlable
{
    protected $casts = [
        'option_values' => 'array',
    ];

    /** @var array<class-string, HtmlSanitizerInterface> */
    protected static array $htmlSanitizers = [];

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

            $value = $this->option_values ?? $this->rawValue ?? $value;
            $value = collect(is_iterable($value) ? $value : Arr::wrap($value))->map(function ($val) {
                if (! is_string($val) || $this->is_html_allowed_on_front) {
                    return $val;
                }

                return html_entity_decode($val, ENT_QUOTES | ENT_HTML5);
            })->all();

            // NOTE: doing it this way properly returns null when there are no values
            if (count($value) <= 1) {
                return Arr::first($value);
            }

            return $value;
        });
    }

    protected function label(): Attribute
    {
        return Attribute::get(function () {
            return is_iterable($this->value)
                ? implode(', ', iterator_to_array($this->value))
                : $this->value;
        });
    }

    public function toHtml(): string
    {
        if ($this->is_html_allowed_on_front) {
            return escape_vue_interpolation($this->sanitizeHtml((string) $this->label));
        }

        $value = $this->value;

        return escape_vue_interpolation(is_iterable($value)
            ? implode(', ', array_map(fn ($val) => e($val), iterator_to_array($value)))
            : e($value));
    }

    public function sanitizeHtml(string $html): string
    {
        return $this->htmlSanitizer()->sanitize($html);
    }

    protected function htmlSanitizer(): HtmlSanitizerInterface
    {
        return static::$htmlSanitizers[static::class] ??= new HtmlSanitizer($this->htmlSanitizerConfig());
    }

    protected function htmlSanitizerConfig(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowElement('iframe', [
                'src', 'width', 'height', 'title', 'allow', 'allowfullscreen',
                'loading', 'referrerpolicy', 'frameborder',
            ])
            ->allowAttribute('class', '*')
            ->allowAttribute('id', '*')
            ->allowAttribute('style', '*')
            ->allowAttribute('data-content-type', '*')
            ->allowAttribute('data-appearance', '*')
            ->allowAttribute('data-element', '*')
            ->allowAttribute('data-pb-style', '*')
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https'])
            ->withMaxInputLength(-1);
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
