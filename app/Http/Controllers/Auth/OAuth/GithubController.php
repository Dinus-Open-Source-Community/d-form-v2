<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class GithubController extends BaseOAuthController
{
    protected function provider(): SocialProvider
    {
        return SocialProvider::Github;
    }

    protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User
    {
        return $linker->resolveGithub($socialiteUser);
    }

    protected function unverifiedEmailMessage(): string
    {
        return 'GitHub tidak mengirim email terverifikasi. Masuk dengan kata sandi atau daftar ulang.';
    }

    protected function loginFailureMessage(): string
    {
        return 'Unable to login with GitHub. Please try again.';
    }
}
