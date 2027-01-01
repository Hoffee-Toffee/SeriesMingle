<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_an_account_without_a_password_is_deleted_by_typing_its_email(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('You sign in with Google.');
        $this->actingAs($user)->delete('/profile', ['email' => 'wrong@example.test'])->assertSessionHasErrorsIn('userDeletion', 'email');
        $this->assertNotNull($user->fresh());

        $this->actingAs($user)->delete('/profile', ['email' => $user->email])->assertRedirect('/');
        $this->assertNull($user->fresh());
    }
}
