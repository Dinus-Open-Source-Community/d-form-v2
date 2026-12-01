<?php

namespace Tests\Unit\Enums;

use App\Enums\SocialProvider;
use Tests\TestCase;

class SocialProviderTest extends TestCase
{
    public function test_it_returns_expected_user_columns(): void
    {
        $this->assertSame('google_id', SocialProvider::Google->userColumn());
        $this->assertSame('github_id', SocialProvider::Github->userColumn());
        $this->assertSame('doscom_sso_id', SocialProvider::DoscomSSO->userColumn());
    }

    public function test_it_returns_expected_labels(): void
    {
        $this->assertSame('Google', SocialProvider::Google->label());
        $this->assertSame('GitHub', SocialProvider::Github->label());
        $this->assertSame('Doscom SSO', SocialProvider::DoscomSSO->label());
    }

    public function test_it_returns_expected_callback_route_names(): void
    {
        $this->assertSame('auth.google.callback', SocialProvider::Google->callbackRouteName());
        $this->assertSame('auth.github.callback', SocialProvider::Github->callbackRouteName());
        $this->assertSame('auth.doscom-sso.callback', SocialProvider::DoscomSSO->callbackRouteName());
    }

    public function test_it_resolves_provider_from_route_parameter(): void
    {
        $this->assertSame(SocialProvider::Google, SocialProvider::fromRoute('google'));
        $this->assertSame(SocialProvider::Github, SocialProvider::fromRoute('github'));
        $this->assertSame(SocialProvider::DoscomSSO, SocialProvider::fromRoute('doscom-sso'));
        $this->assertNull(SocialProvider::fromRoute('doscom'));
        $this->assertNull(SocialProvider::fromRoute('unknown'));
    }

    public function test_it_checks_whether_provider_credentials_are_configured(): void
    {
        config([
            'services.doscom-sso.client_id' => null,
            'services.doscom-sso.client_secret' => null,
        ]);
        $this->assertFalse(SocialProvider::DoscomSSO->isConfigured());

        config([
            'services.doscom-sso.client_id' => 'client-id',
            'services.doscom-sso.client_secret' => null,
        ]);
        $this->assertFalse(SocialProvider::DoscomSSO->isConfigured());

        config([
            'services.doscom-sso.client_id' => 'client-id',
            'services.doscom-sso.client_secret' => 'client-secret',
        ]);
        $this->assertTrue(SocialProvider::DoscomSSO->isConfigured());
    }
}
