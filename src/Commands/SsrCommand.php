<?php

namespace Rapidez\Core\Commands;

use Illuminate\Console\Command;
use Rapidez\Core\Ssr\SsrClient;
use Rapidez\Core\Ssr\SsrProcess;
use Symfony\Component\Process\Process;

class SsrCommand extends Command
{
    protected $signature = 'rapidez:ssr';

    protected $description = 'Start the server side rendering server';

    public function handle(SsrClient $client, SsrProcess $ssr): int
    {
        if ($client->isRunning()) {
            $this->info('The SSR server is already running.');

            return self::SUCCESS;
        }

        if ($problem = $this->problem($ssr)) {
            $this->error($problem);

            return self::FAILURE;
        }

        if (! $ssr->canBlockNetwork()) {
            $this->warn('This Node version can not block network access from templates, use Node 25 or higher.');
        }

        $process = $ssr->create();
        $this->forwardSignals($process);

        return $process->run(fn ($type, $output) => $this->output->write($output));
    }

    protected function problem(SsrProcess $ssr): ?string
    {
        return match (true) {
            ! config('rapidez.ssr.enabled') => 'SSR is not enabled, set RAPIDEZ_SSR=true to enable it.',
            ! file_exists($ssr->bundle())   => 'SSR bundle not found, build it with: node_modules/.bin/vite build --config vite.config.ssr.js',
            ! $ssr->supportsPermissions()   => 'The SSR server needs a Node version with the permission model, use Node 22.13 or higher.',
            default                         => null,
        };
    }

    protected function forwardSignals(Process $process): void
    {
        $this->trap(fn () => [SIGTERM, SIGINT], function (int $signal) use ($process) {
            if ($process->isRunning()) {
                $process->signal($signal);
            }

            return false;
        });
    }
}
