<?php

namespace Rapidez\Core\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\Http\Controllers\ConfigController;
use Throwable;

class RenderVueServerSide
{
    protected int $count = 0;

    public function __construct(protected RequestSsrRender $requestSsrRender) {}

    public function __invoke(string $view, array $data = []): string
    {
        $this->count++;
        $id = 'ssr-listing-' . $this->count;
        $template = view($view, ['ssrId' => $id] + $data)->render();

        if (! $this->shouldRender() || ! $ssr = $this->render($template)) {
            return $template;
        }

        app('view')->startPush(
            'foot',
            '<script type="application/json" id="' . $id . '-results">'
            . json_encode($ssr['results'][0] ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)
            . '</script>',
        );

        return $this->timings($ssr)
            . '<div v-pre data-ssr-listing="' . $id . '">' . $ssr['html'] . '</div>'
            . $template;
    }

    protected function timings(array $ssr): string
    {
        return config('app.debug')
            ? '<!-- SSR: ' . e(json_encode($ssr['timings'] + ['php_total' => $ssr['php_total']])) . ' -->'
            : '';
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

            return ($this->requestSsrRender)([
                'url'              => request()->fullUrlWithoutQuery($ignoredQueryStrings),
                'template'         => $template,
                'config'           => $this->config(),
                'allowed_requests' => $this->allowedRequests(),
                'max_requests'     => (int) config('rapidez.ssr.max_requests'),
            ], remember: (bool) $ignoredQueryStrings);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function allowedRequests(): array
    {
        return collect(config('rapidez.ssr.allowed_requests'))
            ->map(fn ($request) => explode(' ', $request, 2))
            ->map(fn ($request) => ['method' => $request[0], 'url' => url($request[1])])
            ->prepend(['method' => 'POST', 'url' => rtrim(config('rapidez.es_url'), '/') . '/_msearch'])
            ->all();
    }

    protected function config(): array
    {
        $this->runLayoutComposers();

        $config = Cache::rememberForever(
            'ssr-config-' . config('rapidez.store') . '-' . Rapidez::getCacheKey(),
            fn () => array_merge(
                app(ConfigController::class)->getExposedConfigValues(),
                app(ConfigController::class)->getConfig(),
            ),
        );

        return array_merge($config, config('frontend') ?? []);
    }

    protected function runLayoutComposers(): void
    {
        $originalFactory = View::getFacadeRoot();
        $temporaryFactory = clone $originalFactory;
        $temporaryFactory->share('__env', $temporaryFactory);

        View::swap($temporaryFactory);

        try {
            $temporaryFactory->callComposer($temporaryFactory->make('rapidez::layouts.app'));
        } finally {
            View::swap($originalFactory);
        }
    }
}
