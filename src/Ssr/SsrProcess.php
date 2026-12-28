<?php

namespace Rapidez\Core\Ssr;

use Illuminate\Support\Arr;
use Symfony\Component\Process\Process;

class SsrProcess
{
    protected ?array $supportedPermissions = null;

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

    public function supportsPermissions(): bool
    {
        return in_array('--permission', $this->supportedPermissions());
    }

    public function canBlockNetwork(): bool
    {
        return in_array('--allow-net', $this->supportedPermissions());
    }

    protected function permissions(): array
    {
        return [
            ...$this->supportedPermissions(),
            '--allow-child-process',
            '--allow-fs-read=' . dirname($this->bundle()),
            '--allow-fs-read=' . base_path('node_modules'),
        ];
    }

    protected function supportedPermissions(): array
    {
        return $this->supportedPermissions ??= array_values(array_intersect(
            ['--permission', '--allow-net'],
            explode("\n", (new Process(['node', '-p', '[...process.allowedNodeEnvironmentFlags].join("\n")']))->mustRun()->getOutput()),
        ));
    }

    protected function environment(): array
    {
        $inherited = getenv() + $_ENV;

        return [
            ...array_fill_keys(array_keys($inherited), false),
            ...Arr::only($inherited, ['PATH', 'TZ', 'NODE_ENV', 'NODE_EXTRA_CA_CERTS']),
            'RAPIDEZ_SSR_PORT'      => parse_url(config('rapidez.ssr.url'), PHP_URL_PORT) ?: 13714,
            'RAPIDEZ_SSR_PROCESSES' => config('rapidez.ssr.processes'),
            'RAPIDEZ_SSR_MEMORY'    => config('rapidez.ssr.memory'),
            'RAPIDEZ_SSR_QUEUE'     => config('rapidez.ssr.queue'),
            'RAPIDEZ_SSR_TOKEN'     => $this->client->token(),
        ];
    }
}
