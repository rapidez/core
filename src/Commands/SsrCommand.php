<?php

namespace Rapidez\Core\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Throwable;

class SsrCommand extends Command
{
    protected $signature = 'rapidez:ssr';

    protected $description = 'Start the server side rendering server';

    public function handle(): int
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

        if ($this->isRunning()) {
            $this->info('The SSR server is already running.');

            return self::SUCCESS;
        }

        $process = new Process(['node', $bundle], base_path(), [
            'RAPIDEZ_SSR_PORT'   => parse_url(config('rapidez.ssr.url'), PHP_URL_PORT) ?: 13714,
            'RAPIDEZ_SSR_MEMORY' => config('rapidez.ssr.memory'),
            'RAPIDEZ_SSR_QUEUE'  => config('rapidez.ssr.queue'),
        ], timeout: null);

        $this->trap(fn () => [SIGTERM, SIGINT], function (int $signal) use ($process) {
            if ($process->isRunning()) {
                $process->signal($signal);
            }

            return false;
        });

        return $process->run(fn ($type, $output) => $this->output->write($output));
    }

    protected function isRunning(): bool
    {
        try {
            return Http::timeout(2)->get(rtrim(config('rapidez.ssr.url'), '/') . '/health')->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
