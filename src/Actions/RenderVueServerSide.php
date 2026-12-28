<?php

namespace Rapidez\Core\Actions;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\Http\Controllers\ConfigController;
use Throwable;

// POC: sends a Vue template (the Blade output of @ssr) to the Node render
// server and returns the rendered HTML in front of the template, with the
// search results pushed to the foot. When SSR is disabled or fails only the
// template is returned, so the page renders like it always did.
class RenderVueServerSide
{
    protected static int $count = 0;

    public function __construct(protected RememberSsrRender $rememberSsrRender) {}

    public function view(string $view, array $data = []): string
    {
        static::$count++;
        $id = 'ssr-listing-' . static::$count;

        return $this(view($view, ['ssrId' => $id] + $data)->render(), $id);
    }

    public function __invoke(string $template, string $id): string
    {
        if (! $this->shouldRender() || ! $ssr = $this->render($template)) {
            return $template;
        }

        app('view')->startPush(
            'foot',
            '<script type="application/json" id="' . $id . '-results">'
            . json_encode($ssr['results'][0] ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)
            . '</script>',
        );

        return '<!-- SSR: ' . e(json_encode($ssr['timings'] + ['php_total' => $ssr['php_total']])) . ' -->'
            . '<div v-pre data-ssr-listing="' . $id . '">' . $ssr['html'] . '</div>'
            . $template;
    }

    protected function shouldRender(): bool
    {
        return config('rapidez.ssr.enabled') && ! array_diff(
            array_keys(request()->query()),
            config('rapidez.ssr.allowed_query_strings'),
            $this->ignoredQueryStrings(),
        );
    }

    protected function ignoredQueryStrings(): array
    {
        return array_filter(
            array_keys(request()->query()),
            fn ($key) => Str::is(config('rapidez.ssr.ignored_query_strings'), $key),
        );
    }

    protected function render(string $template): ?array
    {
        try {
            $ignoredQueryStrings = $this->ignoredQueryStrings();
            $payload = [
                'url'      => request()->fullUrlWithoutQuery($ignoredQueryStrings),
                'template' => $template,
                'config'   => $this->config(),
            ];

            return $ignoredQueryStrings
                ? ($this->rememberSsrRender)($payload, fn () => $this->requestRender($payload))
                : $this->requestRender($payload);
        } catch (ConnectionException $e) {
            request()->attributes->set('rapidez-ssr-failed', true);
            report($e);

            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function requestRender(array $payload): ?array
    {
        $start = microtime(true);

        $response = Http::timeout(config('rapidez.ssr.timeout'))
            ->post(rtrim(config('rapidez.ssr.url'), '/') . '/render', $payload);

        if ($response->status() === 503) {
            request()->attributes->set('rapidez-ssr-failed', true);
            Log::warning('SSR skipped, too many renders are waiting');

            return null;
        }

        if (! $response->successful()) {
            report(new Exception('SSR failed: ' . $response->json('error', $response->body())));

            return null;
        }

        return $response->json() + ['php_total' => round((microtime(true) - $start) * 1000)];
    }

    // The same config as config.js plus the per request frontend config.
    protected function config(): array
    {
        // TODO: Replace with a frontend config hook, this runs the layout composers twice.
        if (! request()->attributes->get('rapidez-ssr-composed')) {
            request()->attributes->set('rapidez-ssr-composed', true);
            app('view')->callComposer(view('rapidez::layouts.app'));
        }

        $config = Cache::rememberForever(
            'ssr-config-' . config('rapidez.store') . '-' . Rapidez::getCacheKey(),
            fn () => array_merge(
                app(ConfigController::class)->getExposedConfigValues(),
                app(ConfigController::class)->getConfig(),
            ),
        );

        return array_merge($config, config('frontend') ?? []);
    }
}
