<?php

namespace App\Services\Auth\Socialite;

use App\Enums\SocialProvider;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

class DoscomSsoProvider extends AbstractProvider implements ProviderInterface
{
    protected $scopes = ['openid', 'profile', 'email'];

    protected $scopeSeparator = ' ';

    protected function getBaseUrl(): string
    {
        $baseUrl = rtrim((string) config('services.'.SocialProvider::DoscomSSO->value.'.base_url'), '/');

        if ($baseUrl === '') {
            throw new \RuntimeException('Doscom SSO base_url is not configured.');
        }

        return $baseUrl;
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->getBaseUrl().'/authorize', $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->getBaseUrl().'/token';
    }

    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get($this->getBaseUrl().'/userinfo', [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
            ],
        ]);

        return json_decode((string) $response->getBody(), true) ?? [];
    }

    protected function mapUserToObject(array $user): User
    {
        return (new User())->setRaw($user)->map([
            'id' => isset($user['id']) ? (string) $user['id'] : null,
            'nickname' => null,
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'avatar' => $user['avatar_url'] ?? null,
        ]);
    }
}
