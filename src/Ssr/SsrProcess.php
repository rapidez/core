<?php

namespace Rapidez\Core\Ssr;

use Illuminate\Support\Arr;
use Symfony\Component\Process\Process;

class SsrProcess
{
    public const RECOMMENDED_NODE_VERSION = '26.15.1';

    public function __construct(protected SsrClient $client) {}

    public function create(): Process
    {
        return new Process(
            ['node', ...$this->permissions(), $this->bundle()],
            base_path(),
            $this->environment(),
            timeout: null,
        );
    }

    public function bundle(): string
    {
        return base_path('bootstrap/ssr/server.js');
    }

    public function canBlockNetwork(): bool
    {
        return $this->evaluate('process.allowedNodeEnvironmentFlags.has("--allow-net")') === 'true';
    }

    public function hasRecommendedNodeVersion(): bool
    {
        return version_compare($this->evaluate('process.versions.node'), self::RECOMMENDED_NODE_VERSION, '>=');
    }

    protected function evaluate(string $expression): string
    {
        return trim((new Process(['node', '-p', $expression]))->mustRun()->getOutput());
    }

    protected function permissions(): array
    {
        return [
            '--permission',
            '--allow-net',
            '--allow-child-process',
            '--allow-fs-read=' . dirname($this->bundle()),
            '--allow-fs-read=' . base_path('node_modules'),
        ];
    }

    protected function environment(): array
    {
        $inherited = getenv() + $_ENV;

        return [
            ...array_fill_keys(array_keys($inherited), false),
            ...Arr::only($inherited, ['PATH', 'TZ', 'NODE_EXTRA_CA_CERTS']),
            'NODE_ENV'              => config('app.debug') ? 'development' : 'production',
            'RAPIDEZ_SSR_PORT'      => parse_url(config('rapidez.ssr.url'), PHP_URL_PORT) ?: 13714,
            'RAPIDEZ_SSR_PROCESSES' => config('rapidez.ssr.processes'),
            'RAPIDEZ_SSR_MEMORY'    => config('rapidez.ssr.memory'),
            'RAPIDEZ_SSR_QUEUE'     => config('rapidez.ssr.queue'),
            'RAPIDEZ_SSR_TOKEN'     => $this->client->token(),
        ];
    }
}
