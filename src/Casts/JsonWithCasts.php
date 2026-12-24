<?php

namespace Rapidez\Core\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Rapidez\Core\Models\Model;

class JsonWithCasts implements CastsAttributes
{
    /** @var array<string, string> */
    protected array $casts;

    public function __construct(string ...$casts)
    {
        $this->casts = Arr::mapWithKeys($casts, fn (string $cast): array => [
            Str::before($cast, '=') => Str::after($cast, '='),
        ]);
    }

    /** @param array<string, string> $casts */
    public static function of(array $casts): string
    {
        $parameters = collect($casts)->implode(fn (string $type, string $key): string => $key . '=' . $type, ',');

        return static::class . ':' . $parameters;
    }

    public function get($model, $key, $value, $attributes)
    {
        $data = Json::decode($value ?? 'null');

        if (! is_array($data)) {
            return $data;
        }

        // Unfortunately, the only good way to cast things via laravel is instantiating a model.
        $caster = (new Model)
            ->mergeCasts($this->casts)
            ->setRawAttributes($data);

        foreach (array_keys(array_intersect_key($this->casts, $data)) as $castKey) {
            $data[$castKey] = $caster->getAttributeValue($castKey);
        }

        return $data;
    }

    public function set($model, $key, $value, $attributes)
    {
        return is_null($value) ? null : Json::encode($value);
    }
}
