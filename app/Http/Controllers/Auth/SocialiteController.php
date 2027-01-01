<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialiteController extends Controller
{
    /**
     * Redirect the user to Google authentication page.
     */
    public function redirectToGoogle()
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()->route('login')->with(
                'error',
                'Google sign-in is not configured. Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET to your .env file.'
            );
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the callback from Google.
     */
    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            $email = Str::lower((string) $googleUser->getEmail());

            if ($email === '' || ! filter_var($googleUser->user['email_verified'] ?? $googleUser->user['verified_email'] ?? false, FILTER_VALIDATE_BOOL)) {
                return redirect()->route('login')->with('error', 'Your Google account needs a verified email address.');
            }

            $user = User::where('google_id', $googleUser->getId())->first();

            if (! $user) {
                $user = User::firstOrNew(['email' => $email]);

                // Anyone can register an address they don't own. Google has just proven whose it is, so a password
                // set before that must not keep working.
                if ($user->exists && $user->email_verified_at === null) {
                    $user->revokeUnprovenAccess();
                }

                if (! $user->exists) {
                    $user->name = $googleUser->getName() ?? $googleUser->getNickname() ?? 'User';
                }

                $user->email_verified_at ??= now();
            }

            $user->fill([
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
            ])->save();

            Auth::login($user, true);

            return redirect()->intended('/dashboard');
        } catch (\Exception $e) {
            report($e);

            return redirect()->route('login')->with('error', 'Google login failed. Please try again.');
        }
    }
}
