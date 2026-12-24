<?php

namespace Rapidez\Core\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SsrStopCommand extends Command
{
    protected $signature = 'rapidez:ssr:stop';

    protected $description = 'Stop the server side rendering server after the current renders';

    public function handle(): int
    {
        try {
            Http::timeout(5)->post(rtrim(config('rapidez.ssr.url'), '/') . '/shutdown')->throw();
        } catch (ConnectionException) {
            $this->info('The SSR server is not running.');

            return self::SUCCESS;
        }

        $this->info('The SSR server is stopping.');

        return self::SUCCESS;
    }
}
