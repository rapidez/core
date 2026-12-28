<?php

namespace Rapidez\Core;

use BladeUI\Icons\Factory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewComponent;
use Laravel\Mcp\Server\Tool;
use Lcobucci\JWT\Validation\RequiredConstraintsViolated;
use Rapidez\Core\Actions\RenderVueServerSide;
use Rapidez\Core\Auth\MagentoCartTokenGuard;
use Rapidez\Core\Auth\MagentoCustomerTokenGuard;
use Rapidez\Core\Commands\IndexCommand;
use Rapidez\Core\Commands\InstallCommand;
use Rapidez\Core\Commands\InstallTestsCommand;
use Rapidez\Core\Commands\SsrCommand;
use Rapidez\Core\Commands\SsrStopCommand;
use Rapidez\Core\Commands\UpdateIndexCommand;
use Rapidez\Core\Commands\ValidateCommand;
use Rapidez\Core\Events\IndexStoreAfterEvent;
use Rapidez\Core\Events\ProductViewEvent;
use Rapidez\Core\Facades\Rapidez as RapidezFacade;
use Rapidez\Core\Http\Controllers\Fallback\CmsPageController;
use Rapidez\Core\Http\Controllers\Fallback\LegacyFallbackController;
use Rapidez\Core\Http\Controllers\Fallback\UrlRewriteController;
use Rapidez\Core\Http\Middleware\CheckStoreCode;
use Rapidez\Core\Http\Middleware\ConfigForTesting;
use Rapidez\Core\Http\Middleware\DetermineAndSetShop;
use Rapidez\Core\Http\Middleware\PreventCachingFailedSsr;
use Rapidez\Core\Http\Middleware\Uncacheable;
use Rapidez\Core\Listeners\Healthcheck\ElasticsearchHealthcheck;
use Rapidez\Core\Listeners\Healthcheck\MagentoSettingsHealthcheck;
use Rapidez\Core\Listeners\Healthcheck\ModelsHealthcheck;
use Rapidez\Core\Listeners\Healthcheck\OpensearchHealthcheck;
use Rapidez\Core\Listeners\ReportProductView;
use Rapidez\Core\Listeners\UpdateLatestIndexDate;
use Rapidez\Core\Listeners\WarmProductMappings;
use Rapidez\Core\Mcp\Tools\ChangedOverrides;
use Rapidez\Core\Mcp\Tools\ListViewOverrides;
use Rapidez\Core\Mcp\Tools\OverrideUpgradeDiff;
use Rapidez\Core\Mcp\Tools\ViewOverrideDiff;
use Rapidez\Core\Models\Model;
use Rapidez\Core\ViewComponents\PlaceholderComponent;
use Rapidez\Core\ViewDirectives\WidgetDirective;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use TorMorten\Eventy\Facades\Eventy;

class RapidezServiceProvider extends ServiceProvider
{
    protected $configFiles = [
        'attribute-models',
        'frontend',
        'healthcheck',
        'jwt',
        'magento-defaults',
        'models',
        'routing',
        'searchkit',
        'ssr',
        'system',
    ];

    public function boot()
    {
        $this
            ->bootAuth()
            ->bootCommands()
            ->bootPublishables()
            ->bootRoutes()
            ->bootViews()
            ->bootBladeComponents()
            ->bootMiddleware()
            ->bootScout()
            ->bootTranslations()
            ->bootListeners()
            ->bootMacros()
            ->bootUncacheable();
    }

    public function register()
    {
        $this
            ->registerConfigs()
            ->registerBindings()
            ->registerThemes()
            ->registerBladeDirectives()
            ->registerExceptionHandlers()
            ->registerBladeIconConfig()
            ->registerBoostTools();
    }

    protected function bootAuth(): self
    {
        MagentoCustomerTokenGuard::register();
        MagentoCartTokenGuard::register();

        return $this;
    }

    protected function bootCommands(): self
    {
        $this->commands([
            IndexCommand::class,
            UpdateIndexCommand::class,
            ValidateCommand::class,
            InstallCommand::class,
            InstallTestsCommand::class,
            SsrCommand::class,
            SsrStopCommand::class,
        ]);

        return $this;
    }

    protected function bootPublishables(): self
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/rapidez.php' => config_path('rapidez.php'),
            ], 'config');

            foreach ($this->configFiles as $configFile) {
                $this->publishes([
                    __DIR__ . '/../config/rapidez/' . $configFile . '.php' => config_path('rapidez/' . $configFile . '.php'),
                ], 'config');
            }

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/rapidez'),
            ], 'views');

            // We're so explicit here as otherwise the json translations will also be published.
            // That will publish to /lang/vendor/rapidez/nl.json where it will not be loaded
            // by default and; you should keep everything in one place: /lang/nl.json
            foreach (['en', 'nl'] as $lang) {
                $this->publishes([
                    __DIR__ . '/../lang/' . $lang . '/frontend.php' => lang_path('vendor/rapidez/' . $lang . '/frontend.php'),
                ], 'rapidez-translations');
            }

            $this->publishes([
                __DIR__ . '/../resources/payment-icons' => public_path('payment-icons'),
            ], 'payment-icons');
        }

        return $this;
    }

    protected function bootRoutes(): self
    {
        RateLimiter::for('search-analytics', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        if (config('rapidez.routing.enabled')) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
            $this->loadRoutesFrom(__DIR__ . '/../routes/magento-redirects.php');
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        RapidezFacade::addFallbackRoute(UrlRewriteController::class, 5);
        RapidezFacade::addFallbackRoute(CmsPageController::class, 10);
        RapidezFacade::addFallbackRoute(LegacyFallbackController::class, 99999);

        if (! app()->runningInConsole() && config('rapidez.routing.earlyhints.enabled', true)) {
            $this->app->call(function (\Illuminate\Contracts\Http\Kernel $kernel) {
                /** @var \Illuminate\Foundation\Http\Kernel $kernel */
                $middlewares = $kernel->getGlobalMiddleware();
                $middlewares[] = \JustBetter\Http3EarlyHints\Middleware\AddHttp3EarlyHints::class;

                $kernel->setGlobalMiddleware($middlewares);
            });
        }

        return $this;
    }

    protected function prependViewsFrom($path, $namespace)
    {
        $this->callAfterResolving('view', function ($view) use ($path, $namespace) {
            $view->prependNamespace($namespace, $path);

            if (isset($this->app->config['view']['paths']) &&
                is_array($this->app->config['view']['paths'])) {
                foreach (array_reverse($this->app->config['view']['paths']) as $viewPath) {
                    if (is_dir($appPath = $viewPath . '/vendor/' . $namespace)) {
                        $view->prependNamespace($namespace, $appPath);
                    }
                }
            }
        });
    }

    protected function bootViews(): self
    {
        $this->prependViewsFrom(__DIR__ . '/../resources/views', 'rapidez');

        View::addExtension('graphql', 'blade');

        Vite::useScriptTagAttributes(fn (string $src, string $url, ?array $chunk, ?array $manifest) => [
            'data-turbo-track' => str_contains($url, 'app') ? 'reload' : false,
            'defer'            => true,
        ]);

        Vite::useStyleTagAttributes([
            'data-turbo-track' => 'reload',
        ]);

        return $this;
    }

    protected function bootBladeComponents(): self
    {
        Blade::component('placeholder', PlaceholderComponent::class);

        return $this;
    }

    protected function registerBladeDirectives(): self
    {
        Blade::directive('content', function ($expression) {
            return "<?php echo Rapidez::content({$expression}) ?>";
        });

        Blade::directive('widget', function ($expression) {
            return "<?php echo app('widget-directive')->render({$expression}) ?>";
        });

        Blade::directive('block', function ($expression) {
            $blockModel = config('rapidez.models.block');

            return "<?php echo Rapidez::content({$blockModel}::getCachedByIdentifier({$expression})) ?>";
        });

        Blade::directive('config', function ($expression) {
            return "<?php echo Rapidez::config({$expression}) ?>";
        });

        Blade::directive('ssr', function ($expression) {
            return "<?php echo app(\Rapidez\Core\Actions\RenderVueServerSide::class)({$expression}, \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path'])); ?>";
        });

        Blade::directive('turboframe', function (string $frame) {
            return "<?php
\$viewPath = config('rapidez.frontend.turbo_frames')[{$frame}] ?? null;
if (\$viewPath) { echo \$__env->make('rapidez::turbo-frame', [...\Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']), 'frame' => {$frame}, 'viewPath' => \$viewPath, 'isRoute' => false])->render(); }
elseif (!app()->environment('production')) { echo 'Turbo frame \"' . {$frame} .'\" not found'; }
?>";
        });

        Blade::if('storecode', function ($value) {
            $value = is_array($value) ? $value : func_get_args();

            return in_array(config('rapidez.store_code'), $value);
        });

        return $this;
    }

    protected function bootMiddleware(): self
    {
        if ($this->app->runningUnitTests()) {
            $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', ConfigForTesting::class);
        }

        $this->app->make(Kernel::class)->pushMiddleware(DetermineAndSetShop::class);

        $this->app->booted(fn () => $this->app['router']->pushMiddlewareToGroup('web', PreventCachingFailedSsr::class));

        $this->app['router']->aliasMiddleware('store_code', CheckStoreCode::class);
        $this->app['router']->aliasMiddleware('uncacheable', Uncacheable::class);

        return $this;
    }

    protected function bootScout(): self
    {
        config()->set('scout.driver', 'Rapidez\\ScoutElasticSearch\\Engines\\ElasticSearchEngine');

        return $this;
    }

    protected function bootTranslations(): self
    {
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'rapidez');
        $this->loadJsonTranslationsFrom(__DIR__ . '/../lang');

        return $this;
    }

    protected function bootListeners(): self
    {
        Event::listen(ProductViewEvent::class, ReportProductView::class);
        Event::listen(IndexStoreAfterEvent::class, WarmProductMappings::class);

        ModelsHealthcheck::register();
        MagentoSettingsHealthcheck::register();
        ElasticsearchHealthcheck::register();
        OpensearchHealthcheck::register();
        UpdateLatestIndexDate::register();

        return $this;
    }

    protected function bootMacros(): self
    {
        Collection::macro('firstForCurrentStore', function () {
            /** @var Collection $this */
            return $this->filter(function ($value) {
                return in_array($value->store_id, [config('rapidez.store'), 0]);
            })->sortByDesc('store_id')->first();
        });

        ViewComponent::macro('renderOneliner', function () {
            /** @var ViewComponent $this */
            return Str::of($this->render())
                ->replaceMatches('/#.*/m', '')
                ->squish();
        });

        Vite::macro('getPathsByFilenames', function ($filenames) {
            /** @var \Illuminate\Foundation\Vite $this */
            $filenames = is_array($filenames) ? $filenames : func_get_args();
            $manifest = $this->manifest($this->buildDirectory); // @phpstan-ignore-line False positive, the macro bind allows us to access protected properties.

            return array_filter(
                array_map(
                    function ($filename) use ($manifest) {
                        foreach ($manifest as $path => $asset) {
                            if (Str::endsWith($asset['name'] ?? '', $filename) || Str::endsWith($path, $filename)) {
                                return $path;
                            }
                        }
                    },
                    $filenames
                )
            );
        });

        Str::macro(
            'embedUrl',
            function ($url) {
                if (Str::contains($url, 'vimeo')) {
                    $url = str_replace('/vimeo.com', '/player.vimeo.com/video', $url);

                    // Handle private vimeo urls.
                    $hash = null;
                    if (! Str::contains($url, 'progressive_redirect') && Str::substrCount($url, '/') > 4) {
                        $hash = Str::afterLast($url, '/');
                        $url = Str::beforeLast($url, '/');

                        if (Str::contains($hash, '?')) {
                            $url .= '?' . Str::after($hash, '?');
                            $hash = Str::before($hash, '?');
                        }
                    }

                    $paramsToAdd = '?dnt=1&watch_full_video=false&vimeo_logo=false&speed=false&chromecast=false&byline=false&badge=false&ask_ai=false&airplay=false';
                    if ($hash) {
                        $paramsToAdd .= '&h=' . $hash;
                    }

                    if (Str::contains($url, '?')) {
                        $url = str_replace('?', $paramsToAdd . '&', $url);
                    } else {
                        $url .= $paramsToAdd;
                    }

                    return $url;
                }

                if (Str::contains($url, 'youtu.be')) {
                    $url = str_replace('youtu.be', 'www.youtube.com/embed', $url);

                    // Check for start at point and replace it with correct parameter.
                    if (Str::contains($url, '?t=')) {
                        $url = str_replace('?t=', '?start=', $url);
                    }
                }

                if (Str::contains($url, 'youtube.com/watch?v=')) {
                    $url = str_replace('watch?v=', 'embed/', $url);

                    if (Str::contains($url, '&t=')) {
                        $url = str_replace('&t=', '?start=', $url);
                    }
                }

                if (Str::contains($url, 'youtube.com/shorts/')) {
                    $url = str_replace('shorts/', 'embed/', $url);
                }

                if (Str::contains($url, 'youtube.com')) {
                    $url = str_replace('youtube.com', 'youtube-nocookie.com', $url);
                }

                // This avoids SSL issues when using the non-www version
                if (Str::contains($url, '//youtube-nocookie.com')) {
                    $url = str_replace('//youtube-nocookie.com', '//www.youtube-nocookie.com', $url);
                }

                $url .= '&fs=0';

                if (Str::contains($url, '&') && ! Str::contains($url, '?')) {
                    $url = Str::replaceFirst('&', '?', $url);
                }

                return $url;
            }
        );

        EloquentCollection::macro('removeAppends', function (array|string $appendsToRemove) {
            /**
             * @var EloquentCollection $this
             *
             * @see /vendor/laravel/framework/src/Illuminate/Database/Eloquent/Collection.php@setAppends
             */
            return $this->each->removeAppends(...func_get_args());
        });

        Model::macro('removeAppends', function (array|string $appendsToRemove) {
            /** @var Model $this */
            $appendsToRemove = is_array($appendsToRemove) ? $appendsToRemove : func_get_args();

            $this->setAppends(
                Arr::reject(
                    $this->getAppends(), fn ($currentAppends) => in_array($currentAppends, $appendsToRemove)
                )
            );

            return $this;
        });

        return $this;
    }

    protected function bootUncacheable(): static
    {
        Eventy::addFilter('uncacheable.response', function (SymfonyResponse $response) {
            $response->setPrivate();

            return $response;
        });

        return $this;
    }

    protected function registerConfigs(): self
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/rapidez.php', 'rapidez');
        foreach ($this->configFiles as $configFile) {
            $this->mergeConfigFrom(__DIR__ . '/../config/rapidez/' . $configFile . '.php', 'rapidez.' . $configFile);
        }

        if (! config('cache.stores.rapidez:multi', false)) {
            $fallbackDriver = config('cache.default');
            if ($fallbackDriver === 'rapidez:multi') {
                $fallbackDriver = config('cache.multi-fallback', 'file');
                Log::warning('Default cache driver is rapidez:multi, setting fallback driver to ' . $fallbackDriver);
            }

            config()->set('cache.stores.rapidez:multi', [
                'driver' => 'multi',
                'stores' => [
                    'array',
                    $fallbackDriver,
                ],
                'sync_missed_stores' => true,
            ]);
        }

        return $this;
    }

    protected function registerThemes(): self
    {
        if (app()->runningInConsole()) {
            return $this;
        }

        $path = config('rapidez.stores.' . request()->server('MAGE_RUN_CODE', request()->has('_store') && ! app()->isProduction() ? request()->get('_store') : 'default') . '.frontend.theme', config('rapidez.frontend.theme', false));

        if (! $path) {
            return $this;
        }

        config([
            'view.paths' => [
                $path,
                ...config('view.paths'),
            ],
        ]);

        return $this;
    }

    protected function registerBoostTools(): self
    {
        if (! $this->app->runningInConsole() || ! class_exists(Tool::class)) {
            return $this;
        }

        foreach ([ListViewOverrides::class, ViewOverrideDiff::class, ChangedOverrides::class, OverrideUpgradeDiff::class] as $tool) {
            config()->push('boost.mcp.tools.include', $tool);
        }

        return $this;
    }

    protected function registerBindings(): self
    {
        $this->app->singleton('rapidez', Rapidez::class);
        $this->app->scoped(RenderVueServerSide::class);
        $this->app->bind('widget-directive', WidgetDirective::class);

        return $this;
    }

    protected function registerExceptionHandlers(): self
    {
        $exceptionHandler = app(ExceptionHandler::class);

        method_exists($exceptionHandler, 'reportable') && $exceptionHandler
            ->reportable(function (RequiredConstraintsViolated $e) {
                return false;
            });

        method_exists($exceptionHandler, 'renderable') && $exceptionHandler
            ->renderable(function (RequiredConstraintsViolated $e, Request $request) {
                throw new HttpException(401, $e->getMessage(), $e);
            });

        return $this;
    }

    protected function registerBladeIconConfig(): self
    {
        config()->set('blade-icons.attributes.defer', config('blade-icons.attributes.defer', true));

        $this->callAfterResolving(Factory::class, function (Factory $factory) {
            $factory->add('rapidez', [
                'path'   => __DIR__ . '/../resources/svg',
                'prefix' => 'rapidez',
            ]);
        });

        return $this;
    }
}
