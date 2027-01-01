<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\FirebaseTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

/**
 * Signs in people who have an account from the Firebase version, and brings their schedules along.
 */
class FirebaseLoginController extends Controller
{
    public function store(Request $request, FirebaseTokenService $tokens): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:8192'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $claims = $tokens->verify($validated['token']);
        } catch (Throwable $exception) {
            report($exception);
            $this->refuse('That sign-in could not be checked. Please try again.');
        }

        $user = DB::transaction(fn () => match ($claims->firebase->sign_in_provider ?? null) {
            'google.com' => $this->fromGoogle($claims),
            'password' => $this->fromPassword($claims, $validated['password'] ?? null),
            default => $this->refuse('That way of signing in is not supported.'),
        });

        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
    }

    private function fromGoogle(stdClass $claims): User
    {
        $email = Str::lower((string) ($claims->email ?? ''));
        $googleId = $claims->firebase->identities->{'google.com'}[0] ?? null;

        if ($email === '' || ($claims->email_verified ?? false) !== true || ! is_string($googleId)) {
            $this->refuse('Your Google account needs a verified email address.');
        }

        $user = User::where('firebase_uid', $claims->sub)->first()
            ?? User::where('google_id', $googleId)->first()
            ?? User::where('email', $email)->first()
            ?? new User(['name' => $claims->name ?? Str::before($email, '@'), 'email' => $email]);

        // Google has just proven whose address this is, so a password set by someone who hadn't must not keep working
        if ($user->exists && $user->email_verified_at === null) {
            $user->revokeUnprovenAccess();
        }

        if ($user->exists && $user->firebase_uid !== $claims->sub) {
            $this->moveSchedules($user->firebase_uid, $claims->sub);
        }

        $user->fill(['firebase_uid' => $claims->sub, 'google_id' => $googleId, 'avatar' => $claims->picture ?? $user->avatar]);

        if ($user->email === $email) {
            $user->email_verified_at ??= now();
        }

        $user->save();

        return $user;
    }

    private function fromPassword(stdClass $claims, ?string $password): User
    {
        $email = Str::lower((string) ($claims->email ?? ''));
        $user = User::where('firebase_uid', $claims->sub)->first();

        // Once there's a password here, the old one must stop working. An address that already has an account here
        // can't be claimed either: Firebase hands out passwords for addresses nobody has proven to own.
        if ($email === '' || blank($password) || $user?->password !== null || (! $user && User::where('email', $email)->exists())) {
            $this->refuse(trans('auth.failed'));
        }

        $user ??= new User(['name' => $claims->name ?? Str::before($email, '@'), 'email' => $email, 'firebase_uid' => $claims->sub]);
        $user->password = $password;

        if (($claims->email_verified ?? false) === true && $user->email === $email) {
            $user->email_verified_at ??= now();
        }

        $user->save();

        return $user;
    }

    private function moveSchedules(string $from, string $to): void
    {
        Project::where('user_id', $from)->update(['user_id' => $to]);

        // Where both identities were members of a schedule, one membership is enough
        $already = DB::table('project_members')->where('user_id', $to)->pluck('project_id');
        DB::table('project_members')->where('user_id', $from)->whereIn('project_id', $already)->delete();
        DB::table('project_members')->where('user_id', $from)->update(['user_id' => $to]);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}
