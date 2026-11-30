<?php

namespace App\Http\Controllers\Auth\OAuth;

use App\Enums\ProviderConnectionResult;
use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OAuthAccountLinker;
use App\Services\Auth\OAuthConnectionService;
use App\Support\PostAuthDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

abstract class BaseOAuthController extends Controller
{
    /** Sesi intent bind: sekali pakai, berlaku 10 menit. */
    protected const BIND_INTENT_KEY = 'oauth_bind';

    protected const BIND_INTENT_TTL_MINUTES = 10;

    abstract protected function provider(): SocialProvider;

    abstract protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User;

    abstract protected function unverifiedEmailMessage(): string;

    abstract protected function loginFailureMessage(): string;

    public function redirect(): SymfonyRedirectResponse
    {
        $provider = $this->provider();

        if (! $provider->isConfigured()) {
            return $this->flashErrorAndRedirect($provider->label().' belum tersedia di server ini.');
        }

        return Socialite::driver($provider->value)->redirect();
    }

    public function callback(
        Request $request,
        OAuthAccountLinker $linker,
        OAuthConnectionService $connections,
    ): RedirectResponse {
        $bindIntent = $request->session()->pull(self::BIND_INTENT_KEY, null);
        $provider = $this->provider();

        if (Auth::check()) {
            return $this->handleConnectionCallback($request, $provider, $bindIntent, $connections);
        }

        try {
            $socialiteUser = Socialite::driver($provider->value)->user();
            $user = $this->resolveUser($socialiteUser, $linker);

            if ($user === null) {
                return $this->flashErrorAndRedirect($this->unverifiedEmailMessage());
            }

            Auth::login($user);

            return $this->flashSuccessAndRedirectIntended($user);
        } catch (Throwable $e) {
            $this->logOAuthCallbackFailure($provider->value, $request, $e);

            return $this->flashErrorAndRedirect($this->loginFailureMessage());
        }
    }

    /** Mulai bind: tulis intent lalu pakai callback URI yang sudah terdaftar. */
    public function redirectToProvider(Request $request, string $provider): SymfonyRedirectResponse
    {
        $socialProvider = SocialProvider::fromRoute($provider);
        abort_if($socialProvider === null, 404);

        if (! $socialProvider->isConfigured()) {
            return $this->flashConnectionErrorAndRedirect('Belum tersedia di server ini.');
        }

        $sessionUser = $request->user();
        abort_if($sessionUser === null, 403);

        $request->session()->put(self::BIND_INTENT_KEY, [
            'provider' => $socialProvider->value,
            'user_id' => (string) $sessionUser->getKey(),
            'expires_at' => now()->addMinutes(self::BIND_INTENT_TTL_MINUTES)->getTimestamp(),
        ]);

        return Socialite::driver($socialProvider->value)->redirect();
    }

    /** Cabang callback untuk user yang sudah login: bind saja, tanpa Auth::login(). */
    protected function handleConnectionCallback(
        Request $request,
        SocialProvider $provider,
        mixed $intent,
        OAuthConnectionService $connections,
    ): RedirectResponse {
        $sessionUser = $request->user();
        abort_if($sessionUser === null, 403);

        if (! $this->isValidBindIntent($intent, $provider, (string) $sessionUser->getKey())) {
            return $this->flashConnectionErrorAndRedirect(
                'Sesi menghubungkan akun tidak valid atau sudah kedaluwarsa. Silakan coba lagi.',
            );
        }

        try {
            $identity = Socialite::driver($provider->value)->user();
        } catch (Throwable $e) {
            $this->logOAuthCallbackFailure($provider->value, $request, $e);

            return $this->flashConnectionErrorAndRedirect(
                'Gagal menghubungkan akun '.$provider->label().'. Silakan coba lagi.',
            );
        }

        $account = User::query()->findOrFail($sessionUser->getKey());
        $result = $connections->connect($account, $provider, $identity);

        return $this->flashConnectionResultAndRedirect($provider, $result);
    }

    /** Helper untuk mengecek klaim `email_verified` dari raw payload OIDC / OAuth2. */
    protected function hasVerifiedEmail(SocialiteUser $socialiteUser): bool
    {
        return $socialiteUser instanceof SocialiteTwoUser
            && filter_var(
                $socialiteUser->getRaw()['email_verified'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ) === true;
    }

    /** Intent harus milik user ini, provider yang sama, dan belum kedaluwarsa. */
    protected function isValidBindIntent(mixed $intent, SocialProvider $provider, string $userId): bool
    {
        if (! is_array($intent)) {
            return false;
        }

        $intentProvider = $intent['provider'] ?? null;
        $intentUserId = $intent['user_id'] ?? null;
        $expiresAt = $intent['expires_at'] ?? null;

        return is_string($intentProvider)
            && $intentProvider === $provider->value
            && is_string($intentUserId)
            && $intentUserId === $userId
            && is_int($expiresAt)
            && $expiresAt >= now()->getTimestamp();
    }

    protected function flashConnectionResultAndRedirect(
        SocialProvider $provider,
        ProviderConnectionResult $result,
    ): RedirectResponse {
        return match ($result) {
            ProviderConnectionResult::Connected => $this->flashConnectionSuccessAndRedirect(
                'Akun '.$provider->label().' berhasil dihubungkan.',
            ),
            ProviderConnectionResult::AlreadyConnected => $this->flashConnectionSuccessAndRedirect(
                'Akun '.$provider->label().' sudah terhubung.',
            ),
            ProviderConnectionResult::OwnedByAnotherUser => $this->flashConnectionErrorAndRedirect(
                'Akun '.$provider->label().' ini sudah terhubung ke pengguna lain.',
            ),
            default => $this->flashConnectionErrorAndRedirect(
                'Identitas '.$provider->label().' tidak valid. Silakan coba lagi.',
            ),
        };
    }

    protected function flashConnectionSuccessAndRedirect(string $message): RedirectResponse
    {
        return $this->flashConnectionToastAndRedirect('success', $message);
    }

    protected function flashConnectionErrorAndRedirect(string $message): RedirectResponse
    {
        return $this->flashConnectionToastAndRedirect('error', $message);
    }

    protected function flashConnectionToastAndRedirect(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => $type,
            'message' => $message,
        ]);

        return redirect(route('dashboard.profile').'#koneksi');
    }

    protected function flashErrorAndRedirect(string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => 'error',
            'message' => $message,
        ]);

        return redirect()->route('auth.login');
    }

    /** Flash toast sukses lalu lanjut ke intended atau tujuan pasca-login sesuai peran. */
    protected function flashSuccessAndRedirectIntended(User $user): RedirectResponse
    {
        $parts = explode(', ', __('auth.login_success'));

        Inertia::flash('toast', [
            'message' => ($parts[0] ?? 'Welcome').(isset($parts[1]) ? ' — '.$parts[1] : ''),
            'type' => 'success',
        ]);

        return redirect()->intended(PostAuthDestination::urlFor($user));
    }

    /** Record safe OAuth failure metadata without logging provider payloads or exception messages. */
    protected function logOAuthCallbackFailure(string $provider, Request $request, Throwable $exception): void
    {
        $requestId = $request->header('X-Request-ID');

        if (! is_string($requestId) || ! Str::isUuid($requestId)) {
            $requestId = (string) Str::uuid();
        }

        Log::error('oauth_callback_failed', [
            'provider' => $provider,
            'route' => $request->route()?->getName(),
            'request_id' => $requestId,
            'exception_class' => $exception::class,
        ]);
    }
}
