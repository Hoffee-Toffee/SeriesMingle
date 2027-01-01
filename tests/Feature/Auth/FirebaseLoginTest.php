<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.firebase.key' => 'web-key']);
        Http::preventStrayRequests();
        Http::fake(['identitytoolkit.googleapis.com/*' => fn ($request) => $request['password'] === 'old-password'
            ? Http::response(['localId' => 'old-uid', 'email' => $request['email']])
            : Http::response(['error' => ['message' => 'INVALID_LOGIN_CREDENTIALS']], 400)]);
    }

    private function logIn(string $password, string $email = 'Me@example.test'): void
    {
        $this->post('/login', ['email' => $email, 'password' => $password]);
    }

    public function test_an_old_password_works_and_brings_the_schedules_along(): void
    {
        Project::create(['id' => 'mine', 'user_id' => 'old-uid', 'title' => 'Imported']);

        $this->logIn('old-password');

        $this->assertAuthenticated();
        $user = User::sole();
        $this->assertSame(['me@example.test', 'old-uid'], [$user->email, $user->firebase_uid]);
        $this->assertTrue(Hash::check('old-password', $user->password));
        $this->get('/dashboard')->assertSee('Imported');

        $this->post('/logout');
        $this->logIn('old-password', 'me@example.test');
        $this->assertAuthenticated();
        Http::assertSentCount(1);
    }

    public function test_a_wrong_password_is_refused(): void
    {
        $this->logIn('wrong');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_the_old_password_stops_working_once_it_is_changed_here(): void
    {
        User::factory()->create(['email' => 'me@example.test', 'firebase_uid' => 'old-uid', 'password' => 'new-password']);

        $this->logIn('old-password');

        $this->assertGuest();
    }

    public function test_it_cannot_claim_an_account_made_here(): void
    {
        $user = User::factory()->create(['email' => 'me@example.test', 'password' => null, 'google_id' => 'g']);

        $this->logIn('old-password');

        $this->assertGuest();
        $this->assertNull($user->fresh()->password);
    }
}
