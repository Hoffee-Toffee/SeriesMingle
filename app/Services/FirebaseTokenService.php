<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use stdClass;
use UnexpectedValueException;

/**
 * Checks the signed proof of identity that Firebase gives a browser after someone signs in there.
 */
class FirebaseTokenService
{
    private const KEYS_URL = 'https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com';

    /**
     * @throws \Throwable when the token isn't a fresh one, signed by Google, for this project
     */
    public function verify(string $token): stdClass
    {
        $project = config('services.firebase.project_id');

        if (blank($project)) {
            throw new UnexpectedValueException('Firebase sign-in is not configured.');
        }

        $keys = Cache::remember('firebase-token-keys', now()->addHour(), fn () => Http::acceptJson()
            ->connectTimeout(3)->timeout(8)->get(self::KEYS_URL)->throw()->json());

        // Checks the signature and the expiry; the keys only allow RS256
        $claims = JWT::decode($token, JWK::parseKeySet($keys, 'RS256'));

        if (($claims->iss ?? null) !== 'https://securetoken.google.com/'.$project
            || ($claims->aud ?? null) !== $project
            || ! is_string($claims->sub ?? null) || $claims->sub === ''
            || ! is_int($claims->auth_time ?? null) || $claims->auth_time < now()->subMinutes(5)->getTimestamp()) {
            throw new UnexpectedValueException('The Firebase token is not a fresh one for this project.');
        }

        return $claims;
    }
}
