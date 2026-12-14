<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Linkxtr\Links\LinksServiceProvider;

arch()->preset()->php();
arch()->preset()->security();

arch()
    ->expect('Linkxtr\Links')
    ->toUseStrictTypes()
    ->not->toUse(['die', 'dd', 'dump', 'ray']);

arch()
    ->expect('Linkxtr\Links\Contracts')
    ->toBeInterfaces()
    ->toHaveSuffix('Contract');

arch()
    ->expect('Linkxtr\Links\DTOs')
    ->toBeClasses()
    ->toBeFinal()
    ->toBeReadonly();

arch()
    ->expect('Linkxtr\Links\Enums')
    ->toBeEnums();

arch()
    ->expect('Linkxtr\Links\Exceptions')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(RuntimeException::class)
    ->toHaveSuffix('Exception');

arch()
    ->expect('Linkxtr\Links\Facades')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(Facade::class);

arch()
    ->expect('Linkxtr\Links\Http\Controllers')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(Controller::class)
    ->toHaveSuffix('Controller');

arch()
    ->expect('Linkxtr\Links\Jobs')
    ->toBeClasses()
    ->toBeFinal()
    ->toImplement(ShouldQueue::class)
    ->toHaveSuffix('Job');

arch()
    ->expect('Linkxtr\Links\Models')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(Model::class)
    ->ignoring('Linkxtr\Links\Models\Concerns');

arch()
    ->expect('Linkxtr\Links\Models\Concerns')
    ->toBeTraits()
    ->toOnlyBeUsedIn('Linkxtr\Links\Models');

arch()
    ->expect(LinksServiceProvider::class)
    ->toBeClasses()
    ->toBeFinal()
    ->toHaveSuffix('ServiceProvider')
    ->toExtend(ServiceProvider::class)
    ->toHaveMethod('boot')
    ->toHaveMethod('register');
