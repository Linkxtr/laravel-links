<?php

declare(strict_types=1);

namespace Linkxtr\Links\Services;

use Linkxtr\Links\Contracts\GeoDetectorContract;
use Linkxtr\Links\DTOs\GeoLocation;
use Throwable;

final readonly class MaxMindGeoDetector implements GeoDetectorContract
{
    public function __construct(
        private ?string $databasePath = null,
        private string $readerClass = 'GeoIp2\Database\Reader',
    ) {}

    /**
     * Resolve visitor location from a local MaxMind .mmdb database when available.
     *
     * @param  array<string, mixed>  $headers
     */
    public function detect(array $headers, ?string $ipAddress = null): GeoLocation
    {
        $path = $this->databasePath;

        if ($ipAddress === null || $ipAddress === '' || $path === null || ! is_file($path)) {
            return new GeoLocation(null, null);
        }

        $reader = $this->resolveReader($path);

        if ($reader === null) {
            return new GeoLocation(null, null);
        }

        return $this->lookupCity($reader, $ipAddress);
    }

    private function lookupCity(object $reader, string $ipAddress): GeoLocation
    {
        try {
            /** @var callable(string): mixed $cityLookup */
            $cityLookup = [$reader, 'city'];
            $record = $cityLookup($ipAddress);
        } catch (Throwable) {
            return new GeoLocation(null, null);
        }

        if (! is_object($record)) {
            return new GeoLocation(null, null);
        }

        return $this->extractLocation($record);
    }

    private function resolveReader(string $path): ?object
    {
        $className = $this->readerClass;

        if (! class_exists($className)) {
            return null;
        }

        return new $className($path);
    }

    private function extractLocation(object $record): GeoLocation
    {
        /** @var object{country?: object{isoCode?: string|null}|null, city?: object{name?: string|null}|null} $typedRecord */
        $typedRecord = $record;

        $countryCode = null;
        $country = $typedRecord->country ?? null;
        if (is_object($country)) {
            $isoRaw = $country->isoCode ?? null;
            if (is_string($isoRaw)) {
                $iso = strtoupper(trim($isoRaw));
                if (preg_match('/^[A-Z]{2}$/', $iso) === 1) {
                    $countryCode = $iso;
                }
            }
        }

        $cityName = null;
        $city = $typedRecord->city ?? null;
        if (is_object($city)) {
            $nameRaw = $city->name ?? null;
            if (is_string($nameRaw)) {
                $trimmed = trim($nameRaw);
                if ($trimmed !== '') {
                    $cityName = substr($trimmed, 0, 100);
                }
            }
        }

        return new GeoLocation($countryCode, $cityName);
    }
}
