<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Lets people from the Firebase version in with the password they already have. It's asked once: the password is
 * then kept here, hashed, and Firebase's no longer counts.
 */
class FirebaseLoginService
{
    public function attempt(string $email, string $password): ?User
    {
        $key = config('services.firebase.key');

        if (blank($key)) {
            return null;
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->withQueryParameters(['key' => $key])
                ->post('https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword', [
                    'email' => $email,
                    'password' => $password,
                    'returnSecureToken' => true,
                ]);
        } catch (ConnectionException $exception) {
            report($exception);

            return null;
        }

        $firebaseUid = $response->json('localId');

        if (! $response->successful() || ! is_string($firebaseUid) || $firebaseUid === '') {
            return null;
        }

        $user = User::where('firebase_uid', $firebaseUid)->first();

        if ($user) {
            // Once there's a password here, the old one must stop working
            if ($user->password !== null) {
                return null;
            }
        } elseif (User::where('email', Str::lower($email))->exists()) {
            // Firebase doesn't say the address was ever verified, so this can't claim an account made here
            return null;
        } else {
            $user = new User([
                'name' => $response->json('displayName') ?: Str::before($email, '@'),
                'email' => Str::lower($email),
                'firebase_uid' => $firebaseUid,
            ]);
        }

        $user->password = $password;
        $user->save();

        return $user;
    }
}
