<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\LinksServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $migration = require __DIR__.'/../../database/migrations/create_laravel_links_tables.php.stub';
        $migration->up();

        Schema::create('fake_owners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    protected function getPackageProviders($app): array
    {
        return [
            LinksServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Links' => Links::class,
        ];
    }
}
