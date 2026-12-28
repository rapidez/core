<?php

namespace Rapidez\Core\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Rapidez\Core\SsrClient;
use Symfony\Component\Process\Process;
use Throwable;

class SsrCommand extends Command
{
    protected $signature = 'rapidez:ssr';

    protected $description = 'Start the server side rendering server';

    public function handle(SsrClient $client): int
    {
        if (! config('rapidez.ssr.enabled')) {
            $this->error('SSR is not enabled, set RAPIDEZ_SSR=true to enable it.');

            return self::FAILURE;
        }

        $bundle = base_path('bootstrap/ssr/server.js');

        if (! file_exists($bundle)) {
            $this->error('SSR bundle not found, build it with: node_modules/.bin/vite build --config vite.config.ssr.js');

            return self::FAILURE;
        }

        if ($this->isRunning($client)) {
            $this->info('The SSR server is already running.');

            return self::SUCCESS;
        }

        if (! $permissions = $this->permissions()) {
            $this->error('The SSR server needs a Node version with the permission model, use Node 22.13 or higher.');

            return self::FAILURE;
        }

        $process = new Process(['node', ...$permissions, $bundle], base_path(), $this->environment($client), timeout: null);

        $this->trap(fn () => [SIGTERM, SIGINT], function (int $signal) use ($process) {
            if ($process->isRunning()) {
                $process->signal($signal);
            }

            return false;
        });

        return $process->run(fn ($type, $output) => $this->output->write($output));
    }

    protected function permissions(): array
    {
        $process = new Process(['node', '-p', '["--permission", "--allow-net"].filter((flag) => process.allowedNodeEnvironmentFlags.has(flag)).join(" ")']);
        $supported = array_filter(explode(' ', trim($process->mustRun()->getOutput())));

        return in_array('--permission', $supported) ? [
            ...$supported,
            '--allow-fs-read=' . base_path('bootstrap/ssr'),
            '--allow-fs-read=' . base_path('node_modules'),
        ] : [];
    }

    protected function environment(SsrClient $client): array
    {
        $inherited = getenv() + $_ENV;

        return [
            ...array_fill_keys(array_keys($inherited), false),
            ...Arr::only($inherited, ['PATH', 'TZ', 'NODE_ENV', 'NODE_EXTRA_CA_CERTS']),
            'RAPIDEZ_SSR_PORT'   => parse_url(config('rapidez.ssr.url'), PHP_URL_PORT) ?: 13714,
            'RAPIDEZ_SSR_MEMORY' => config('rapidez.ssr.memory'),
            'RAPIDEZ_SSR_QUEUE'  => config('rapidez.ssr.queue'),
            'RAPIDEZ_SSR_TOKEN'  => $client->token(),
        ];
    }

    protected function isRunning(SsrClient $client): bool
    {
        try {
            return $client->request(timeout: 2)->get('health')->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
