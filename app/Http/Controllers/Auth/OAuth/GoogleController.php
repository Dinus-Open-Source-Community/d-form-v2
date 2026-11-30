<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Two\User as SocialiteTwoUser;

/**
 * Controller untuk menangani alur autentikasi dan penautan akun
 * melalui penyedia layanan Google OAuth.
 */
class GoogleController extends BaseOAuthController
{
    /**
     * Mendapatkan enum penyedia layanan sosial/OAuth untuk Google.
     *
     * @return \App\Enums\SocialProvider
     */
    protected function provider(): SocialProvider
    {
        return SocialProvider::Google;
    }

    /**
     * Memetakan atau menemukan model User lokal berdasarkan data pengguna dari Google OAuth,
     * disertai pengecekan klaim `email_verified` dari payload mentah OAuth2.
     *
     * @param  \Laravel\Socialite\Contracts\User  $socialiteUser  Objek pengguna dari Socialite.
     * @param  \App\Services\Auth\OAuthAccountLinker  $linker  Layanan penautan akun OAuth.
     * @return \App\Models\User|null Model pengguna jika berhasil dipetakan, atau null jika ditolak.
     */
    protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User
    {
        $emailVerified = $socialiteUser instanceof SocialiteTwoUser
            && filter_var(
                $socialiteUser->getRaw()['email_verified'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ) === true;

        return $linker->resolveGoogle($socialiteUser, $emailVerified);
    }

    /**
     * Mendapatkan pesan galat ketika alamat email dari akun Google belum terverifikasi.
     *
     * @return string
     */
    protected function unverifiedEmailMessage(): string
    {
        return 'Email Google belum terverifikasi. Masuk dengan kata sandi atau daftar ulang.';
    }

    /**
     * Mendapatkan pesan galat ketika proses login melalui Google OAuth mengalami kegagalan.
     *
     * @return string
     */
    protected function loginFailureMessage(): string
    {
        return 'Unable to login with Google. Please try again.';
    }
}
