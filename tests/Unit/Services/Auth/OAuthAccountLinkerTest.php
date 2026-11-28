<?php

namespace Tests\Unit\Services\Auth;

use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OAuthAccountLinkerTest extends TestCase
{
    use RefreshDatabase;

    private OAuthAccountLinker $linker;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('member');
        $this->linker = new OAuthAccountLinker();
    }

    public function test_it_creates_new_member_user_when_doscom_sso_email_is_verified(): void
    {
        $socialiteUser = $this->makeSocialiteUser([
            'id' => '42',
            'name' => 'Siti Aminah',
            'email' => 'Siti@Doscom.org ',
            'avatar' => 'https://cdn.doscom.org/avatars/42.png',
        ]);

        $user = $this->linker->resolveDoscomSSO($socialiteUser, true);

        $this->assertNotNull($user);
        $this->assertSame('Siti Aminah', $user->name);
        $this->assertSame('siti@doscom.org', $user->email);
        $this->assertSame('42', $user->doscom_sso_id);
        $this->assertSame('https://cdn.doscom.org/avatars/42.png', $user->avatar);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('member'));
    }

    public function test_it_returns_null_when_doscom_sso_email_is_not_verified(): void
    {
        $socialiteUser = $this->makeSocialiteUser([
            'id' => '42',
            'name' => 'Siti Aminah',
            'email' => 'siti@doscom.org',
        ]);

        $user = $this->linker->resolveDoscomSSO($socialiteUser, false);

        $this->assertNull($user);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_links_doscom_sso_to_existing_user_by_normalized_email(): void
    {
        $existing = User::factory()->create([
            'email' => 'budi@doscom.org',
            'doscom_sso_id' => null,
            'avatar' => null,
            'email_verified_at' => null,
        ]);

        $socialiteUser = $this->makeSocialiteUser([
            'id' => '99',
            'name' => 'Budi SSO',
            'email' => 'BUDI@doscom.org',
            'avatar' => 'https://cdn.doscom.org/avatars/99.png',
        ]);

        $resolved = $this->linker->resolveDoscomSSO($socialiteUser, true);

        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->is($existing));
        $this->assertSame('99', $resolved->fresh()->doscom_sso_id);
        $this->assertSame('https://cdn.doscom.org/avatars/99.png', $resolved->fresh()->avatar);
        $this->assertNotNull($resolved->fresh()->email_verified_at);
    }

    public function test_it_rejects_linking_when_email_is_already_bound_to_different_doscom_sso_id(): void
    {
        User::factory()->create([
            'email' => 'budi@doscom.org',
            'doscom_sso_id' => '100',
        ]);

        $socialiteUser = $this->makeSocialiteUser([
            'id' => '999',
            'name' => 'Penyerang',
            'email' => 'budi@doscom.org',
        ]);

        $resolved = $this->linker->resolveDoscomSSO($socialiteUser, true);

        $this->assertNull($resolved);
    }

    public function test_it_resolves_directly_by_doscom_sso_id_without_overwriting_existing_avatar(): void
    {
        $existing = User::factory()->create([
            'email' => 'lama@doscom.org',
            'doscom_sso_id' => '77',
            'avatar' => 'https://app.test/local-avatar.png',
        ]);

        $socialiteUser = $this->makeSocialiteUser([
            'id' => '77',
            'name' => 'Budi Baru',
            'email' => 'baru@doscom.org',
            'avatar' => 'https://cdn.doscom.org/avatars/77.png',
        ]);

        $resolved = $this->linker->resolveDoscomSSO($socialiteUser, true);

        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->is($existing));
        $this->assertSame('https://app.test/local-avatar.png', $resolved->fresh()->avatar);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeSocialiteUser(array $attributes): SocialiteTwoUser
    {
        return (new SocialiteTwoUser())
            ->setRaw($attributes)
            ->map([
                'id' => $attributes['id'] ?? null,
                'nickname' => $attributes['nickname'] ?? null,
                'name' => $attributes['name'] ?? null,
                'email' => $attributes['email'] ?? null,
                'avatar' => $attributes['avatar'] ?? null,
            ]);
    }
}
