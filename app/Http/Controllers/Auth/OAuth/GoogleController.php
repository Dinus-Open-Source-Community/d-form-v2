<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Two\User as SocialiteTwoUser;

class GoogleController extends BaseOAuthController
{
    protected function provider(): SocialProvider
    {
        return SocialProvider::Google;
    }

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

    protected function unverifiedEmailMessage(): string
    {
        return 'Email Google belum terverifikasi. Masuk dengan kata sandi atau daftar ulang.';
    }

    protected function loginFailureMessage(): string
    {
        return 'Unable to login with Google. Please try again.';
    }
}
