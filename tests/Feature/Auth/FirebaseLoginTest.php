<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FirebaseLoginTest extends TestCase
{
    use RefreshDatabase;

    private static ?string $key = null;

    private static ?string $otherKey = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$key ??= $this->newKey();
        self::$otherKey ??= $this->newKey();
        $public = openssl_pkey_get_details(openssl_pkey_get_private(self::$key))['rsa'];
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        config(['services.firebase.project_id' => 'series-mingle']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [
            ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $encode($public['n']), 'e' => $encode($public['e'])],
        ]])]);
    }

    private function newKey(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);

        return $pem;
    }

    private function claims(string $provider, array $changes = []): array
    {
        return [
            'iss' => 'https://securetoken.google.com/series-mingle', 'aud' => 'series-mingle', 'sub' => 'old-uid',
            'iat' => time() - 5, 'auth_time' => time() - 5, 'exp' => time() + 3600,
            'email' => 'me@example.test', 'email_verified' => $provider === 'google.com',
            'firebase' => ['sign_in_provider' => $provider, 'identities' => ['google.com' => ['google-1']]],
            ...$changes,
        ];
    }

    private function signIn(array $claims, ?string $password = null, ?string $key = null): TestResponse
    {
        return $this->postJson('/auth/firebase', ['token' => JWT::encode($claims, $key ?? self::$key, 'RS256', 'k1'), 'password' => $password]);
    }

    public function test_an_old_password_works_and_brings_the_schedules_along(): void
    {
        Project::create(['id' => 'mine', 'user_id' => 'old-uid', 'title' => 'Imported']);

        $this->signIn($this->claims('password'), 'old-password')->assertOk()->assertJson(['redirect' => route('dashboard')]);

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->get('/dashboard')->assertSee('Imported');

        $this->post('/logout');
        $this->post('/login', ['email' => 'me@example.test', 'password' => 'old-password']);
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('badTokens')]
    public function test_a_proof_that_is_not_genuine_is_refused(array $changes, bool $wrongKey = false): void
    {
        $this->signIn($this->claims('google.com', $changes), key: $wrongKey ? self::$otherKey : null)->assertUnprocessable();

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public static function badTokens(): array
    {
        return [
            'signed by someone else' => [[], true],
            'another project' => [['aud' => 'other', 'iss' => 'https://securetoken.google.com/other']],
            'another issuer' => [['iss' => 'https://accounts.google.com']],
            'expired' => [['exp' => time() - 10]],
            'signed in long ago' => [['auth_time' => time() - 3600]],
            'nobody' => [['sub' => '']],
            'unverified address' => [['email_verified' => false]],
            'anonymous' => [['firebase' => ['sign_in_provider' => 'anonymous']]],
        ];
    }

    public function test_an_unsigned_proof_is_refused(): void
    {
        $part = fn (array $value) => rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');

        $this->postJson('/auth/firebase', ['token' => $part(['alg' => 'none', 'kid' => 'k1']).'.'.$part($this->claims('google.com')).'.'])
            ->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_the_old_password_stops_working_once_there_is_one_here(): void
    {
        $user = User::factory()->create(['email' => 'me@example.test', 'firebase_uid' => 'old-uid', 'password' => 'new-password']);

        $this->signIn($this->claims('password'), 'old-password')->assertUnprocessable();

        $this->assertGuest();
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_an_old_password_cannot_claim_an_account_made_here(): void
    {
        $user = User::factory()->create(['email' => 'me@example.test', 'password' => null, 'google_id' => 'google-1']);

        $this->signIn($this->claims('password'), 'old-password')->assertUnprocessable();

        $this->assertGuest();
        $this->assertNull($user->fresh()->password);
    }

    public function test_google_joins_an_account_made_here_with_the_old_schedules(): void
    {
        $user = User::factory()->create(['email' => 'me@example.test']);
        $new = Project::create(['user_id' => $user->firebase_uid, 'title' => 'New']);
        $old = Project::create(['user_id' => 'old-uid', 'title' => 'Old']);
        $shared = Project::create(['user_id' => 'someone', 'title' => 'Shared']);
        $shared->members()->attach([$user->firebase_uid]);

        $this->signIn($this->claims('google.com'))->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertEqualsCanonicalizing([$new->id, $old->id], $user->fresh()->projects()->pluck('id')->all());
        $this->assertDatabaseHas('project_members', ['project_id' => $shared->id, 'user_id' => 'old-uid']);
        $this->assertNotNull($user->fresh()->password);
    }

    public function test_google_shuts_out_whoever_registered_the_address_first(): void
    {
        $squatter = User::factory()->unverified()->create(['email' => 'me@example.test', 'password' => 'squatters-password']);

        $this->signIn($this->claims('google.com'))->assertOk();

        $this->assertNull($squatter->fresh()->password);
    }
}
