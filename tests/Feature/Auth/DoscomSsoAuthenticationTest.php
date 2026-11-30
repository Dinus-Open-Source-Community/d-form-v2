<?php

namespace Tests\Feature\Auth;

use App\Enums\SocialProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Mockery;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DoscomSsoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('member');

        config([
            'services.doscom-sso' => [
                'base_url' => 'https://sso.doscom.org',
                'client_id' => 'doscom-client-id',
                'client_secret' => 'doscom-client-secret',
                'redirect' => 'http://localhost/auth/doscom-sso/callback',
            ],
        ]);
    }

    public function test_guest_is_redirected_to_doscom_sso_authorize_endpoint(): void
    {
        $response = $this->get(route('auth.doscom-sso'));

        $response->assertRedirect();
        $location = $response->headers->get('Location');

        $this->assertNotNull($location);
        $this->assertStringStartsWith('https://sso.doscom.org/authorize?', $location);
        $this->assertStringContainsString('client_id=doscom-client-id', $location);
    }

    public function test_it_redirects_to_login_with_error_when_doscom_sso_is_not_configured(): void
    {
        config([
            'services.doscom-sso.client_id' => null,
            'services.doscom-sso.client_secret' => null,
        ]);

        $response = $this->get(route('auth.doscom-sso'));

        $response->assertRedirect(route('auth.login'));
        $this->assertGuest();
    }

    public function test_guest_can_authenticate_via_doscom_sso_callback_with_verified_email(): void
    {
        $this->mockDoscomUser(
            id: '15',
            name: 'Andi Pratama',
            email: 'andi@doscom.org',
            avatarUrl: 'https://cdn.doscom.org/avatars/15.png',
            emailVerified: true,
        );

        $response = $this->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect();
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'email' => 'andi@doscom.org',
            'doscom_sso_id' => '15',
            'avatar' => 'https://cdn.doscom.org/avatars/15.png',
        ]);
    }

    public function test_guest_callback_is_rejected_when_doscom_email_is_unverified(): void
    {
        $this->mockDoscomUser(
            id: '16',
            name: 'Belum Verifikasi',
            email: 'unverified@doscom.org',
            avatarUrl: null,
            emailVerified: false,
        );

        $response = $this->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect(route('auth.login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'unverified@doscom.org']);
    }

    public function test_callback_handles_provider_exception_gracefully_and_logs_safe_metadata(): void
    {
        Log::spy();

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')
            ->once()
            ->andThrow(new RuntimeException('Sensitive token payload leak'));

        Socialite::shouldReceive('driver')
            ->with(SocialProvider::DoscomSSO->value)
            ->once()
            ->andReturn($driver);

        $response = $this->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect(route('auth.login'));
        $this->assertGuest();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'oauth_callback_failed'
                    && $context['provider'] === 'doscom-sso'
                    && $context['exception_class'] === RuntimeException::class
                    && ! array_key_exists('exception_message', $context);
            });
    }

    public function test_authenticated_user_can_bind_doscom_sso_with_valid_bind_intent(): void
    {
        $user = User::factory()->create([
            'email' => 'lokal@example.com',
            'doscom_sso_id' => null,
        ]);

        $this->mockDoscomUser(
            id: '88',
            name: 'Akun Doscom',
            email: 'beda@doscom.org',
            avatarUrl: null,
            emailVerified: true,
        );

        $response = $this->actingAs($user)
            ->withSession([
                'oauth_bind' => [
                    'provider' => SocialProvider::DoscomSSO->value,
                    'user_id' => (string) $user->getKey(),
                    'expires_at' => now()->addMinutes(5)->getTimestamp(),
                ],
            ])
            ->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect(route('dashboard.profile').'#koneksi');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('88', $user->fresh()->doscom_sso_id);
    }

    public function test_authenticated_user_cannot_bind_when_bind_intent_is_expired_or_missing(): void
    {
        $user = User::factory()->create([
            'doscom_sso_id' => null,
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'oauth_bind' => [
                    'provider' => SocialProvider::DoscomSSO->value,
                    'user_id' => (string) $user->getKey(),
                    'expires_at' => now()->subMinute()->getTimestamp(),
                ],
            ])
            ->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect(route('dashboard.profile').'#koneksi');
        $this->assertNull($user->fresh()->doscom_sso_id);
    }

    public function test_authenticated_user_cannot_bind_doscom_account_already_owned_by_another_user(): void
    {
        User::factory()->create([
            'doscom_sso_id' => '55',
        ]);

        $currentUser = User::factory()->create([
            'doscom_sso_id' => null,
        ]);

        $this->mockDoscomUser(
            id: '55',
            name: 'Milik Orang Lain',
            email: 'other@doscom.org',
            avatarUrl: null,
            emailVerified: true,
        );

        $response = $this->actingAs($currentUser)
            ->withSession([
                'oauth_bind' => [
                    'provider' => SocialProvider::DoscomSSO->value,
                    'user_id' => (string) $currentUser->getKey(),
                    'expires_at' => now()->addMinutes(5)->getTimestamp(),
                ],
            ])
            ->get(route('auth.doscom-sso.callback'));

        $response->assertRedirect(route('dashboard.profile').'#koneksi');
        $this->assertNull($currentUser->fresh()->doscom_sso_id);
    }

    private function mockDoscomUser(
        string $id,
        string $name,
        string $email,
        ?string $avatarUrl,
        bool $emailVerified,
    ): void {
        $raw = [
            'id' => (int) $id,
            'name' => $name,
            'email' => $email,
            'avatar_url' => $avatarUrl,
            'email_verified' => $emailVerified,
        ];

        $socialiteUser = (new SocialiteTwoUser())
            ->setRaw($raw)
            ->map([
                'id' => $id,
                'nickname' => null,
                'name' => $name,
                'email' => $email,
                'avatar' => $avatarUrl,
            ]);

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')
            ->once()
            ->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')
            ->with(SocialProvider::DoscomSSO->value)
            ->once()
            ->andReturn($driver);
    }
}
