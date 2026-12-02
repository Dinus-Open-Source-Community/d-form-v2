<?php

namespace App\Providers;

use App\Http\Middleware\StressBypassThrottle;
use App\Support\Security\ProductionSecurityPolicy;
use App\Support\Security\SecurityEnvironment;
use App\Support\Security\SessionCookieSettings;
use Illuminate\Support\ServiceProvider;

class SecurityServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->assertProductionSafe();
        $this->aliasStressThrottleBypass();
    }

    /** Fail fast when production security settings are unsafe. */
    public function assertProductionSafe(): void
    {
        $policy = new ProductionSecurityPolicy();

        $policy->assertProductionSafe(new SessionCookieSettings(
            isProduction: SecurityEnvironment::isProduction(),
            secure: SecurityEnvironment::flag(config('session.secure'), false),
            httpOnly: SecurityEnvironment::flag(config('session.http_only'), true),
            sameSite: SecurityEnvironment::sameSite(config('session.same_site')),
        ));

        $policy->assertCspModeSafe(
            SecurityEnvironment::cspMode(config('security.csp.mode')),
            SecurityEnvironment::flag(config('security.csp.allow_off_in_production'), false),
        );

        $policy->assertCspReportUriFirstParty(config('security.csp.report_uri'));
    }

    private function aliasStressThrottleBypass(): void
    {
        // Uji beban non-production boleh melewati rate limiter lewat STRESS_BYPASS_THROTTLE.
        if (! SecurityEnvironment::isProduction() && (bool) config('stress.bypass_throttle')) {
            app('router')->aliasMiddleware('throttle', StressBypassThrottle::class);
        }
    }
}
