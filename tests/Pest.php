<?php

declare(strict_types=1);

use Tests\Support\FakeMaxMindReader;
use Tests\Support\TestCase;

uses(TestCase::class)->afterEach(function (): void {
    FakeMaxMindReader::$shouldThrow = false;
    FakeMaxMindReader::$returnNonObject = false;
    FakeMaxMindReader::$countryCode = 'EG';
    FakeMaxMindReader::$cityName = 'Cairo';
})->in('Unit', 'Feature');
