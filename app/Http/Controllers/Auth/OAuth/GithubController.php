<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Controller untuk menangani alur autentikasi dan penautan akun
 * melalui penyedia layanan GitHub OAuth.
 */
class GithubController extends BaseOAuthController
{
    /**
     * Mendapatkan enum penyedia layanan sosial/OAuth untuk GitHub.
     *
     * @return \App\Enums\SocialProvider
     */
    protected function provider(): SocialProvider
    {
        return SocialProvider::Github;
    }

    /**
     * Memetakan atau menemukan model User lokal berdasarkan data pengguna dari GitHub.
     *
     * @param  \Laravel\Socialite\Contracts\User  $socialiteUser  Objek pengguna dari Socialite.
     * @param  \App\Services\Auth\OAuthAccountLinker  $linker  Layanan penautan akun OAuth.
     * @return \App\Models\User|null Model pengguna jika berhasil dipetakan, atau null jika ditolak.
     */
    protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User
    {
        return $linker->resolveGithub($socialiteUser);
    }

    /**
     * Mendapatkan pesan galat ketika akun GitHub tidak mengirimkan alamat email terverifikasi.
     *
     * @return string
     */
    protected function unverifiedEmailMessage(): string
    {
        return 'GitHub tidak mengirim email terverifikasi. Masuk dengan kata sandi atau daftar ulang.';
    }

    /**
     * Mendapatkan pesan galat ketika proses login melalui GitHub OAuth mengalami kegagalan.
     *
     * @return string
     */
    protected function loginFailureMessage(): string
    {
        return 'Unable to login with GitHub. Please try again.';
    }
}
