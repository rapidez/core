<?php

namespace Rapidez\Core\Models\Traits;

use Elastic\Elasticsearch\Client as ElasticsearchClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable as ScoutSearchable;
use OpenSearch\Client as OpenSearchClient;
use Rapidez\Core\Index\WithDefaultAnalyzer;
use Rapidez\Core\Index\WithSynonyms;
use Rapidez\ScoutElasticSearch\Creator\Helper;
use Rapidez\ScoutElasticSearch\Creator\ProxyClient;
use TorMorten\Eventy\Facades\Eventy;

trait Searchable
{
    use ScoutSearchable;

    public static ?string $indexName;

    /**
     * {@inheritdoc}
     */
    public function toSearchableArray(): array
    {
        return Eventy::filter('index.' . static::getModelName() . '.data', $this->toArray(), $this);
    }

    abstract public static function getModelName(): string;

    public static function getIndexName(): string
    {
        return static::$indexName ?? Str::snake(Str::pluralStudly(class_basename(static::class)));
    }

    public function searchableAs(): string
    {
        return implode('_', array_values([
            config('scout.prefix'),
            static::getIndexName(),
            config('rapidez.store'),
        ]));
    }

    public static function synonymFields(): array
    {
        return [];
    }

    protected static function indexMapping(): array
    {
        return [];
    }

    protected static function indexSettings(): array
    {
        return [];
    }

    public static function getIndexMapping(): array
    {
        $synonymFields = Eventy::filter('index.' . static::getModelName() . '.synonym-fields', static::synonymFields());

        return static::filter('mapping', [...static::indexMapping(), [WithSynonyms::class, 'fields' => $synonymFields]]);
    }

    public static function getIndexSettings(): array
    {
        return static::filter('settings', [...static::indexSettings(), WithDefaultAnalyzer::class, WithSynonyms::class]);
    }

    private static function filter($type, $initialValue): array
    {
        [$data, $classes] = collect(Eventy::filter('index.' . static::getModelName() . '.' . $type, $initialValue))
            ->partition(fn ($value, $key) => is_string($key));

        $data = $data->toArray();

        // Execute all the classes and merge their output with the data
        $classes
            ->map(Arr::wrap(...))
            ->filter(fn ($class) => count($class))
            ->each(function ($class) use ($type, &$data) {
                $object = app($class[0], array_slice($class, 1));
                $function = 'get' . ucfirst($type);
                if (method_exists($object, $function)) {
                    $data = $type === 'mapping'
                        ? array_replace_recursive($data, $object->{$function}())
                        : array_merge_recursive($data, $object->{$function}());
                }
            });

        return $data;
    }

    public static function getIndexedMapping(): array
    {
        $index = (new self)->searchableAs();

        return Cache::rememberForever('elastic_mappings_' . $index, function () use ($index) {
            /** @var ElasticsearchClient|OpenSearchClient $client */
            $client = resolve(ProxyClient::class);

            $exists = Helper::convertToBool($client->indices()->exists(['index' => $index]));
            if (! $exists) {
                return [];
            }

            $data = Helper::convertToArray($client->indices()->get(['index' => $index]));

            return Arr::first($data)['mappings']['properties'] ?? [];
        });
    }
}
