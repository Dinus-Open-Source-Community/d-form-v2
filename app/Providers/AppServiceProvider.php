<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Bootstrap global application services. */
    public function boot(): void
    {
        Carbon::setLocale(App::getLocale());

        // Temporary scan-test helper: redirect ALL outgoing mail to one inbox.
        // Active only on local + MAIL_TEST_REDIRECT set. Production untouched.
        $testRedirect = config('mail.test_redirect');
        if ($this->app->environment('local') && filled($testRedirect)) {
            Mail::alwaysTo($testRedirect);
        }
    }
}
