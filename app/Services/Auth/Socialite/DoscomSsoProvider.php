<?php

namespace App\Services\Auth\Socialite;

use App\Enums\SocialProvider;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * Provider kustom Laravel Socialite untuk menangani autentikasi OAuth2
 * melalui layanan Doscom SSO.
 */
class DoscomSsoProvider extends AbstractProvider implements ProviderInterface
{
    /**
     * Daftar scope izin yang diminta ke layanan Doscom SSO.
     *
     * @var array<int, string>
     */
    protected $scopes = ['openid', 'profile', 'email'];

    /**
     * Karakter pemisah antar scope dalam parameter URL permintaan OAuth.
     *
     * @var string
     */
    protected $scopeSeparator = ' ';

    /**
     * Mengambil dan memvalidasi URL dasar (base URL) layanan Doscom SSO dari konfigurasi.
     *
     * @return string URL dasar Doscom SSO tanpa garis miring di akhir.
     *
     * @throws \RuntimeException Jika konfigurasi `base_url` untuk Doscom SSO kosong atau belum diatur.
     */
    protected function getBaseUrl(): string
    {
        $baseUrl = rtrim((string) config('services.'.SocialProvider::DoscomSSO->value.'.base_url'), '/');

        if ($baseUrl === '') {
            throw new \RuntimeException('Doscom SSO base_url is not configured.');
        }

        return $baseUrl;
    }

    /**
     * Membangun URL otorisasi untuk mengarahkan pengguna ke halaman login Doscom SSO.
     *
     * @param  string  $state  Token acak untuk mencegah serangan CSRF selama proses OAuth.
     * @return string URL lengkap tujuan otorisasi.
     */
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->getBaseUrl().'/authorize', $state);
    }

    /**
     * Mendapatkan URL endpoint untuk menukarkan kode otorisasi dengan access token.
     *
     * @return string URL endpoint token Doscom SSO.
     */
    protected function getTokenUrl(): string
    {
        return $this->getBaseUrl().'/token';
    }

    /**
     * Client HTTP berbatas waktu untuk pertukaran token dan userinfo.
     *
     * Tanpa override ini Socialite memakai `new Client([])` tanpa timeout, sehingga
     * callback login menggantung selama server SSO menggantung. Client yang sudah
     * dipasang lewat `setHttpClient()` (dipakai tes) tetap dihormati.
     *
     * @return \GuzzleHttp\Client
     */
    protected function getHttpClient()
    {
        if ($this->httpClient === null) {
            $this->httpClient = OAuthHttpClientFactory::make(SocialProvider::DoscomSSO->value);
        }

        return $this->httpClient;
    }

    /**
     * Mengambil data profil mentah pengguna dari endpoint userinfo menggunakan access token.
     *
     * @param  string  $token  Access token yang diterima dari proses pertukaran token.
     * @return array<string, mixed> Data atribut profil pengguna dalam bentuk array asosiatif.
     */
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

    /**
     * Memetakan array data mentah pengguna dari Doscom SSO menjadi objek User milik Socialite.
     *
     * @param  array<string, mixed>  $user  Data profil mentah pengguna dari endpoint userinfo.
     * @return \Laravel\Socialite\Two\User Objek User Socialite yang sudah terstandarisasi.
     */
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
