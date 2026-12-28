<?php

namespace Rapidez\Core\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Rapidez\Core\Ssr\SsrClient;

class SsrStopCommand extends Command
{
    protected $signature = 'rapidez:ssr:stop';

    protected $description = 'Stop the server side rendering server after the current renders';

    public function handle(SsrClient $client): int
    {
        try {
            $client->request(timeout: 5)->post('shutdown')->throw();
        } catch (ConnectionException) {
            $this->info('The SSR server is not running.');

            return self::SUCCESS;
        }

        $this->info('The SSR server is stopping.');

        return self::SUCCESS;
    }
}
