<?php

namespace Tests\Unit\Routing;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Named rate limiters wajib didaftarkan dari service provider. Saat route:cache
 * aktif (produksi), route file tidak dimuat sehingga limiter yang dideklarasikan
 * di sana hilang dan request ber-throttle gagal dengan MissingRateLimiterException.
 */
class RouteRateLimiterPlacementTest extends TestCase
{
    public function test_route_files_do_not_register_rate_limiters(): void
    {
        $offenders = [];

        foreach (File::allFiles(base_path('routes')) as $routeFile) {
            if (str_contains($routeFile->getContents(), 'RateLimiter::for(')) {
                $offenders[] = $routeFile->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'Rate limiter harus didaftarkan di service provider, bukan di route file.');
    }
}
