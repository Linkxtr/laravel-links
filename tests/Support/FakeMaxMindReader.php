<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use stdClass;

final class FakeMaxMindReader
{
    public static bool $shouldThrow = false;

    public static bool $returnNonObject = false;

    public static ?string $countryCode = 'EG';

    public static ?string $cityName = 'Cairo';

    public function __construct(public readonly string $filename) {}

    public function city(): mixed
    {
        if (self::$shouldThrow) {
            throw new RuntimeException('Corrupt MMDB database');
        }
        if (self::$returnNonObject) {
            return 'not-an-object';
        }

        $country = new stdClass;
        $country->isoCode = self::$countryCode;

        $city = new stdClass;
        $city->name = self::$cityName;

        $record = new stdClass;
        $record->country = $country;
        $record->city = $city;

        return $record;
    }
}
