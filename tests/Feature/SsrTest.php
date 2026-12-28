<?php

namespace Rapidez\Core\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Rapidez\Core\Ssr\SsrClient;
use Rapidez\Core\Tests\TestCase;
use Rapidez\ScoutElasticSearch\ElasticSearchServiceProvider;
use TorMorten\Eventy\Facades\Eventy;

class SsrTest extends TestCase
{
    protected const SERVER_HTML = '<p>Rendered by Vue</p>';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key'             => 'base64:' . base64_encode(str_repeat('a', 32)),
            'elasticsearch.host'  => 'http://elasticsearch.test:9200',
            'rapidez.ssr.enabled' => true,
        ]);
        Cache::flush();
        View::addNamespace('test', __DIR__ . '/../views');
        Route::middleware('web')->get('ssr-test', fn () => Blade::render("@ssr('test::listing')"));
        Eventy::addFilter('uncacheable.response', static fn ($response) => $response->header('X-Uncacheable', '1'));
    }

    public static function urls(): array
    {
        return [
            'no parameters'     => ['/ssr-test', true],
            'search and page'   => ['/ssr-test?q=drill&page=2', true],
            'marketing'         => ['/ssr-test?utm_new=1&gclid=2', true],
            'filter'            => ['/ssr-test?brand[0]=Bosch', false],
            'filter with click' => ['/ssr-test?brand[0]=Bosch&gclid=2', false],
        ];
    }

    public static function failures(): array
    {
        return [
            'server is down'         => [null, false],
            'server is busy'         => [503, false],
            'render process stopped' => [502, false],
            'template error'         => [500, true],
        ];
    }

    #[Test]
    public function listing_is_rendered_by_the_ssr_server()
    {
        config([
            'rapidez.es_url'               => 'http://elasticsearch.test:9200',
            'rapidez.ssr.allowed_requests' => ['POST /api/prices'],
            'rapidez.ssr.max_requests'     => 3,
        ]);
        $this->fakeRender();

        $this->visit('/ssr-test?q=drill&gclid=click')
            ->assertSee(self::SERVER_HTML, false)
            ->assertSee('<listing>ssr-listing-1</listing>', false)
            ->assertHeaderMissing('X-Uncacheable');

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer ' . app(SsrClient::class)->token())
            && $request['url'] === url('ssr-test?q=drill')
            && $request['max_requests'] === 3
            && $request['allowed_requests'] === [
                ['method' => 'POST', 'url' => 'http://elasticsearch.test:9200/_msearch'],
                ['method' => 'POST', 'url' => url('api/prices')],
            ]);
    }

    #[Test]
    public function layout_composers_only_add_config()
    {
        $this->fakeRender();
        View::composer('rapidez::layouts.app', function ($view) {
            config(['frontend.from_composer' => true]);
            $view->getFactory()->startPush('foot', 'pushed by view');
            View::startPush('foot', 'pushed by facade');
            Blade::render("@push('foot') pushed by template @endpush");
        });
        Route::middleware('web')->get('ssr-stack-test', fn () => Blade::render("@ssr('test::listing') @stack('foot')"));

        $this->visit('/ssr-stack-test')
            ->assertSee('ssr-listing-1-results')
            ->assertDontSee('pushed by');

        Http::assertSent(fn (Request $request) => $request['config']['from_composer'] === true);
    }

    #[Test]
    #[DataProvider('urls')]
    public function only_urls_with_known_parameters_are_rendered(string $url, bool $rendered)
    {
        $this->fakeRender();

        $this->visit($url);

        Http::assertSentCount($rendered ? 1 : 0);
    }

    #[Test]
    public function only_renders_for_ad_clicks_are_reused()
    {
        $this->fakeRender();

        $this->visit('/ssr-test?gclid=1');
        $this->visit('/ssr-test?gclid=2')->assertSee(self::SERVER_HTML, false);
        Http::assertSentCount(1);

        $this->visit('/ssr-test');
        $this->visit('/ssr-test');
        Http::assertSentCount(3);
    }

    #[Test]
    #[DataProvider('failures')]
    public function page_works_without_ssr_when_rendering_fails(?int $status, bool $cacheable)
    {
        Http::fake(['*/render' => $status ? Http::response(['error' => 'Failed'], $status) : Http::failedConnection()]);

        $response = $this->visit('/ssr-test')
            ->assertOk()
            ->assertSee('<listing>', false)
            ->assertDontSee('data-ssr-listing');

        Http::assertSentCount(1);
        $this->assertSame($cacheable, ! $response->headers->has('X-Uncacheable'));
    }

    protected function getPackageProviders($app)
    {
        return [
            ...parent::getPackageProviders($app),
            ElasticSearchServiceProvider::class,
        ];
    }

    protected function fakeRender(): void
    {
        Http::fake(['*/render' => Http::response(['html' => self::SERVER_HTML, 'results' => [], 'timings' => []])]);
    }

    protected function visit(string $url): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->get($url);
    }
}
