<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class LocationPickerAnswer implements ValidationRule
{
    private const EARTH_MEAN_RADIUS_METERS = 6_371_008.8;

    /**
     * @param  array{
     *     center: array<string, mixed>|null,
     *     radius_meters: float|null,
     *     radius_configured: bool
     * }  $configuration
     */
    public function __construct(private readonly array $configuration)
    {
    }

    /** Validate a location payload and its optional distance from the configured center. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === []) {
            return;
        }

        if (! is_array($value) || array_is_list($value)) {
            $fail('Lokasi harus berisi koordinat dan label yang valid.');

            return;
        }

        if (array_diff(array_keys($value), ['lat', 'lng', 'label']) !== []) {
            $fail('Lokasi hanya boleh berisi lat, lng, dan label.');

            return;
        }

        $latitude = self::coordinate($value['lat'] ?? null, -90, 90);
        $longitude = self::coordinate($value['lng'] ?? null, -180, 180);
        $label = $value['label'] ?? null;

        if (
            $latitude === null
            || $longitude === null
            || ! is_string($label)
            || trim($label) === ''
            || mb_strlen($label) > 120
        ) {
            $fail('Lokasi harus memiliki koordinat yang valid dan label maksimal 120 karakter.');

            return;
        }

        if (! ($this->configuration['radius_configured'] ?? false)) {
            return;
        }

        $center = $this->configuration['center'] ?? null;
        $radiusMeters = $this->configuration['radius_meters'] ?? null;
        $centerLatitude = is_array($center)
            ? self::coordinate($center['lat'] ?? null, -90, 90)
            : null;
        $centerLongitude = is_array($center)
            ? self::coordinate($center['lng'] ?? null, -180, 180)
            : null;

        if (
            $centerLatitude === null
            || $centerLongitude === null
            || ! is_float($radiusMeters)
            || ! is_finite($radiusMeters)
            || $radiusMeters < 0
            || floor($radiusMeters) !== $radiusMeters
        ) {
            $fail('Batas radius lokasi tidak valid. Muat ulang formulir dan coba lagi.');

            return;
        }

        if (self::distanceMeters($latitude, $longitude, $centerLatitude, $centerLongitude) > $radiusMeters) {
            $fail('Lokasi yang dipilih berada di luar radius yang diizinkan.');
        }
    }

    private static function coordinate(mixed $value, float $minimum, float $maximum): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $coordinate = (float) $value;
        if (! is_finite($coordinate) || $coordinate < $minimum || $coordinate > $maximum) {
            return null;
        }

        return $coordinate;
    }

    private static function distanceMeters(
        float $latitude,
        float $longitude,
        float $centerLatitude,
        float $centerLongitude,
    ): float {
        $latitudeDifference = deg2rad($centerLatitude - $latitude);
        $longitudeDifference = deg2rad($centerLongitude - $longitude);
        $latitude = deg2rad($latitude);
        $centerLatitude = deg2rad($centerLatitude);

        $haversine = sin($latitudeDifference / 2) ** 2
            + cos($latitude) * cos($centerLatitude) * sin($longitudeDifference / 2) ** 2;
        $haversine = max(0.0, min(1.0, $haversine));

        return self::EARTH_MEAN_RADIUS_METERS * 2 * atan2(sqrt($haversine), sqrt(1 - $haversine));
    }
}
