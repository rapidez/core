<?php

namespace Rapidez\Core\Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Rapidez\Core\Facades\Rapidez;
use Rapidez\Core\RapidezServiceProvider;
use Rapidez\LaravelMultiCache\MultiStoreServiceProvider;
use TorMorten\Eventy\EventServiceProvider;

class TestCase extends BaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDatabase($this->app);

        Rapidez::setStore(1);
    }

    protected function getPackageProviders($app)
    {
        return [
            EventServiceProvider::class,
            MultiStoreServiceProvider::class,
            RapidezServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app)
    {
        return [
            'Rapidez' => Rapidez::class,
        ];
    }

    protected function setUpDatabase($app)
    {
        if (Schema::hasTable('yotpo_sync')) {
            return;
        }

        fwrite(STDOUT, 'A Magento 2 database dump is being imported.' . PHP_EOL);

        exec(strtr('mysql -h HOST -P PORT -u USERNAME -pPASSWORD DATABASE < DUMP', [
            'HOST'     => config('database.connections.mysql.host'),
            'PORT'     => config('database.connections.mysql.port'),
            'USERNAME' => config('database.connections.mysql.username'),
            'PASSWORD' => config('database.connections.mysql.password'),
            'DATABASE' => config('database.connections.mysql.database'),
            'DUMP'     => __DIR__ . '/database/dump.sql',
        ]));

        fwrite(STDOUT, 'Done' . PHP_EOL);

        // Reconnect the DB because the dump causes the existing connection to be broken
        DB::reconnect();
    }

    protected function getEnvironmentSetUp($app)
    {
        //
    }
}
