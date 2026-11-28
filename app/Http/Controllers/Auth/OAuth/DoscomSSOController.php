<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Two\User as SocialiteTwoUser;

class DoscomSSOController extends BaseOAuthController
{
    protected function provider(): SocialProvider
    {
        return SocialProvider::DoscomSSO;
    }

    protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User
    {
        $emailVerified = $socialiteUser instanceof SocialiteTwoUser
            && filter_var(
                $socialiteUser->getRaw()['email_verified'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ) === true;

        return $linker->resolveDoscomSSO($socialiteUser, $emailVerified);
    }

    protected function unverifiedEmailMessage(): string
    {
        return 'Email akun Doscom belum terverifikasi. Silakan verifikasi terlebih dahulu.';
    }

    protected function loginFailureMessage(): string
    {
        return 'Gagal masuk dengan akun Doscom. Silakan coba lagi.';
    }
}
