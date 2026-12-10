<?php

declare(strict_types=1);

namespace YTassy\Tycms\Tests\Unit\Plugins\Tracking;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use YTassy\Tycms\CoreExts\Tracking\GeoIp\GeoIpLookup;

final class GeoIpLookupTest extends TestCase
{
    #[Test]
    public function countryDetailOnlyReturnsCountryFields(): void
    {
        $result = GeoIpLookup::mapRecord($this->record(), 'country');

        self::assertSame([
            'country_code' => 'FR',
            'country_name' => 'France',
        ], $result);
    }

    #[Test]
    public function regionDetailAddsTheMostSpecificSubdivision(): void
    {
        $result = GeoIpLookup::mapRecord($this->record(), 'region');

        self::assertSame('Île-de-France', $result['region']);
        self::assertArrayNotHasKey('city', $result);
        self::assertArrayNotHasKey('latitude', $result);
    }

    #[Test]
    public function cityDetailAddsCityAndCoordinates(): void
    {
        $result = GeoIpLookup::mapRecord($this->record(), 'city');

        self::assertSame('Paris', $result['city']);
        self::assertSame(48.8566, $result['latitude']);
        self::assertSame(2.3522, $result['longitude']);
    }

    #[Test]
    public function missingFieldsBecomeNull(): void
    {
        $result = GeoIpLookup::mapRecord((object) [], 'city');

        self::assertNull($result['country_code']);
        self::assertNull($result['country_name']);
        self::assertNull($result['region']);
        self::assertNull($result['city']);
        self::assertNull($result['latitude']);
        self::assertNull($result['longitude']);
    }

    private function record(): object
    {
        return (object) [
            'country' => (object) ['isoCode' => 'fr', 'name' => 'France'],
            'mostSpecificSubdivision' => (object) ['name' => 'Île-de-France'],
            'city' => (object) ['name' => 'Paris'],
            'location' => (object) ['latitude' => 48.8566, 'longitude' => 2.3522],
        ];
    }
}
