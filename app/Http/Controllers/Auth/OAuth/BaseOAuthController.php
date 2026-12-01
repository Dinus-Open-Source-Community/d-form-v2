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

/**
 * Controller dasar abstrak untuk menangani alur autentikasi dan penautan akun
 * (account linking/binding) penyedia OAuth / SSO.
 */
abstract class BaseOAuthController extends Controller
{
    /**
     * Kunci sesi untuk menyimpan intent penautan akun sekali pakai.
     *
     * @var string
     */
    protected const BIND_INTENT_KEY = 'oauth_bind';

    /**
     * Masa berlaku intent penautan akun dalam satuan menit.
     *
     * @var int
     */
    protected const BIND_INTENT_TTL_MINUTES = 10;

    /**
     * Mendapatkan enum penyedia layanan sosial/OAuth yang ditangani oleh controller turunan.
     *
     * @return \App\Enums\SocialProvider
     */
    abstract protected function provider(): SocialProvider;

    /**
     * Memetakan atau menemukan model User lokal berdasarkan data pengguna dari Socialite.
     *
     * @param  \Laravel\Socialite\Contracts\User  $socialiteUser  Objek pengguna dari penyedia OAuth.
     * @param  \App\Services\Auth\OAuthAccountLinker  $linker  Layanan penautan akun OAuth.
     * @return \App\Models\User|null Model pengguna jika valid, atau null jika ditolak (misal email belum terverifikasi).
     */
    abstract protected function resolveUser(SocialiteUser $socialiteUser, OAuthAccountLinker $linker): ?User;

    /**
     * Mendapatkan pesan galat ketika alamat email dari penyedia OAuth belum terverifikasi.
     *
     * @return string
     */
    abstract protected function unverifiedEmailMessage(): string;

    /**
     * Mendapatkan pesan galat ketika proses login OAuth gagal secara umum.
     *
     * @return string
     */
    abstract protected function loginFailureMessage(): string;

    /**
     * Mengarahkan pengguna ke halaman otorisasi penyedia OAuth untuk proses login.
     *
     * @return \Symfony\Component\HttpFoundation\RedirectResponse
     */
    public function redirect(): SymfonyRedirectResponse
    {
        $provider = $this->provider();

        if (! $provider->isConfigured()) {
            return $this->flashErrorAndRedirect($provider->label().' belum tersedia di server ini.');
        }

        return Socialite::driver($provider->value)->redirect();
    }

    /**
     * Menangani callback dari penyedia OAuth baik untuk alur login baru maupun
     * alur penautan akun bagi pengguna yang sudah terautentikasi.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Services\Auth\OAuthAccountLinker  $linker
     * @param  \App\Services\Auth\OAuthConnectionService  $connections
     * @return \Illuminate\Http\RedirectResponse
     */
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

    /**
     * Memulai proses penautan akun OAuth bagi pengguna yang sedang login dengan
     * menyimpan intent di sesi sebelum mengarahkan ke penyedia OAuth.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $provider  Slug/nama rute penyedia OAuth.
     * @return \Symfony\Component\HttpFoundation\RedirectResponse
     */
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

    /**
     * Menangani callback penautan akun (account binding) untuk pengguna yang sudah login
     * tanpa memanggil `Auth::login()`.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Enums\SocialProvider  $provider
     * @param  mixed  $intent  Data intent sesi yang diambil sebelumnya.
     * @param  \App\Services\Auth\OAuthConnectionService  $connections
     * @return \Illuminate\Http\RedirectResponse
     */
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

    /**
     * Memeriksa apakah klaim `email_verified` pada payload mentah OIDC / OAuth2 bernilai benar.
     *
     * @param  \Laravel\Socialite\Contracts\User  $socialiteUser
     * @return bool
     */
    protected function hasVerifiedEmail(SocialiteUser $socialiteUser): bool
    {
        return $socialiteUser instanceof SocialiteTwoUser
            && filter_var(
                $socialiteUser->getRaw()['email_verified'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ) === true;
    }

    /**
     * Memvalidasi bahwa intent penautan akun sesuai dengan ID pengguna saat ini,
     * penyedia OAuth yang sama, dan belum melewati batas waktu kedaluwarsa.
     *
     * @param  mixed  $intent  Data intent dari sesi.
     * @param  \App\Enums\SocialProvider  $provider  Penyedia OAuth saat ini.
     * @param  string  $userId  ID pengguna yang sedang login.
     * @return bool
     */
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

    /**
     * Menampilkan pesan notifikasi berdasarkan hasil penautan akun dan mengarahkan ke profil.
     *
     * @param  \App\Enums\SocialProvider  $provider
     * @param  \App\Enums\ProviderConnectionResult  $result
     * @return \Illuminate\Http\RedirectResponse
     */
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

    /**
     * Mengirim flash toast sukses penautan akun dan mengarahkan ke bagian koneksi profil.
     *
     * @param  string  $message
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function flashConnectionSuccessAndRedirect(string $message): RedirectResponse
    {
        return $this->flashConnectionToastAndRedirect('success', $message);
    }

    /**
     * Mengirim flash toast galat penautan akun dan mengarahkan ke bagian koneksi profil.
     *
     * @param  string  $message
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function flashConnectionErrorAndRedirect(string $message): RedirectResponse
    {
        return $this->flashConnectionToastAndRedirect('error', $message);
    }

    /**
     * Mengirim flash toast Inertia dan mengarahkan pengguna ke halaman pengaturan koneksi profil.
     *
     * @param  string  $type  Tipe notifikasi toast (misal: 'success' atau 'error').
     * @param  string  $message  Pesan notifikasi yang akan ditampilkan.
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function flashConnectionToastAndRedirect(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => $type,
            'message' => $message,
        ]);

        return redirect(route('dashboard.profile').'#koneksi');
    }

    /**
     * Mengirim flash toast galat dan mengarahkan pengguna kembali ke halaman login.
     *
     * @param  string  $message
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function flashErrorAndRedirect(string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => 'error',
            'message' => $message,
        ]);

        return redirect()->route('auth.login');
    }

    /**
     * Mengirim flash toast sukses login dan mengarahkan pengguna ke URL tujuan (intended)
     * atau halaman default sesuai perannya.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function flashSuccessAndRedirectIntended(User $user): RedirectResponse
    {
        $parts = explode(', ', __('auth.login_success'));

        Inertia::flash('toast', [
            'message' => ($parts[0] ?? 'Welcome').(isset($parts[1]) ? ' — '.$parts[1] : ''),
            'type' => 'success',
        ]);

        return redirect()->intended(PostAuthDestination::urlFor($user));
    }

    /**
     * Mencatat metadata kegagalan callback OAuth ke log secara aman tanpa
     * menyertakan payload sensitif dari penyedia maupun pesan pengecualian mentah.
     *
     * @param  string  $provider  Nama/slug penyedia OAuth.
     * @param  \Illuminate\Http\Request  $request  Objek permintaan HTTP saat ini.
     * @param  \Throwable  $exception  Pengecualian yang terjadi selama proses callback.
     * @return void
     */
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
