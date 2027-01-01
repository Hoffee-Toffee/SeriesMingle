<?php

namespace Tests\Feature;

use App\Jobs\FetchImdbIds;
use App\Livewire\Dashboard;
use App\Livewire\ProjectEditor;
use App\Models\Project;
use App\Models\User;
use App\Services\ScheduleGeneratorService;
use App\Services\TmdbService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function project(User $owner, array $attributes = []): Project
    {
        return Project::create(['user_id' => $owner->firebase_uid, 'title' => 'Mine', 'layers' => [], 'data' => [], ...$attributes]);
    }

    private function signInWithGoogle(string $email, bool $verified = true): void
    {
        $google = (new GoogleUser)->setRaw(['email_verified' => $verified])->map(['id' => 'google-1', 'name' => 'Real Owner', 'email' => $email, 'avatar' => null]);
        Socialite::shouldReceive('driver->user')->andReturn($google);

        $this->get('/auth/google/callback');
    }

    public function test_google_sign_in_shuts_out_whoever_registered_the_address_first(): void
    {
        $squatter = User::factory()->unverified()->create(['email' => 'victim@example.test', 'password' => 'squatters-password']);

        $this->signInWithGoogle('Victim@example.test');

        $this->assertAuthenticatedAs($squatter->fresh());
        $this->assertNull($squatter->fresh()->password);
        $this->assertNotNull($squatter->fresh()->email_verified_at);
    }

    public function test_google_sign_in_keeps_the_password_of_a_verified_account(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test', 'password' => 'own-password']);

        $this->signInWithGoogle('owner@example.test');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('own-password', $user->fresh()->password));
    }

    public function test_google_sign_in_refuses_an_unverified_address(): void
    {
        User::factory()->create(['email' => 'victim@example.test']);

        $this->signInWithGoogle('victim@example.test', verified: false);

        $this->assertGuest();
    }

    #[DataProvider('lockedProperties')]
    public function test_the_page_cannot_set_the_editor_state_directly(string $property, mixed $value): void
    {
        $owner = User::factory()->create();
        $editor = Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $this->project($owner)]);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $editor->set($property, $value);
    }

    public static function lockedProperties(): array
    {
        return [
            ['layers', [[['ref' => ['custom', 1]]]]],
            ['mediaData', ['custom' => [1 => ['repeat' => PHP_INT_MAX]]]],
            ['mediaData.custom', []],
            ['searchResults', [['id' => 'x', 'media_type' => 'book']]],
            ['bookmark', 'x'],
            ['streak', 1],
            ['knownVersion', 1],
        ];
    }

    public function test_losing_access_stops_an_editor_that_is_already_open(): void
    {
        $member = User::factory()->create();
        $project = $this->project(User::factory()->create());
        $project->members()->attach($member->firebase_uid);
        $editor = Livewire::actingAs($member)->test(ProjectEditor::class, ['project' => $project])->assertOk();

        $project->members()->detach($member->firebase_uid);

        $editor->call('$refresh')->assertNotFound();
    }

    public function test_strangers_cannot_clone_or_delete(): void
    {
        $project = $this->project(User::factory()->create());
        $dashboard = fn () => Livewire::actingAs(User::factory()->create())->test(Dashboard::class);

        $dashboard()->call('cloneProject', $project->id)->assertNotFound();
        $dashboard()->call('deleteProject', $project->id);

        $this->assertSame(1, Project::count());
    }

    public function test_a_clone_is_complete_but_does_not_share_access(): void
    {
        $owner = User::factory()->create();
        $project = $this->project($owner, ['titles' => ['Films'], 'bookmark' => '0-1']);
        $project->members()->attach(User::factory()->create()->firebase_uid);

        Livewire::actingAs($owner)->test(Dashboard::class)->call('cloneProject', $project->id);

        $clone = Project::where('title', "Clone of 'Mine'")->sole();
        $this->assertSame(['Films'], $clone->titles);
        $this->assertSame('0-1', $clone->bookmark);
        $this->assertSame(0, $clone->members()->count());
    }

    public function test_an_edit_from_a_stale_page_does_not_overwrite_a_newer_one(): void
    {
        $owner = User::factory()->create();
        $project = $this->project($owner);
        $stale = Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $project]);
        $fresh = Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $project]);

        $fresh->call('addLayer')->call('updateLayerTitle', 0, 'Newer');
        $stale->call('updateLayerTitle', 0, 'Older')->assertSee('changed somewhere else')->assertSet('titles.0', 'Newer');
        $this->assertSame('Newer', $project->fresh()->titles[0]);

        $stale->call('updateLayerTitle', 0, 'Newest')->assertDontSee('changed somewhere else');
        $this->assertSame('Newest', $project->fresh()->titles[0]);
    }

    public function test_huge_repeats_are_limited_when_set_and_when_imported(): void
    {
        $owner = User::factory()->create();
        $project = $this->project($owner);

        Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $project])
            ->call('addCustomEntry', 0)
            ->call('updateCustomSetting', 0, 0, 'repeat', '999999999')
            ->assertSet('mediaData.custom.1.repeat', ScheduleGeneratorService::MAX_REPEAT);

        $schedule = app(ScheduleGeneratorService::class)->generate(
            [[['ref' => ['custom', 1]]]],
            ['custom' => [1 => ['id' => 1, 'type' => 'custom', 'title' => 'Big', 'repeat' => 999999999, 'runtime' => 1]]],
        );
        $this->assertCount(ScheduleGeneratorService::MAX_REPEAT, $schedule['schedule']);
    }

    public function test_imported_ids_cannot_break_out_of_the_bookmark_button(): void
    {
        $owner = User::factory()->create();
        $id = "x');alert(1);('";
        $project = $this->project($owner, [
            'layers' => [[0 => [['ref' => ['custom', $id]]]]],
            'data' => ['custom' => [$id => ['id' => $id, 'type' => 'custom', 'title' => 'T', 'repeat' => 2, 'runtime' => 30]]],
        ]);

        $html = $this->actingAs($owner)->get(route('project.show', $project))->assertOk()->getContent();

        preg_match_all('/toggleBookmark\((.*?)\)"/', $html, $calls);
        $this->assertNotEmpty($calls[1]);
        $this->assertStringNotContainsString("');alert(1)", html_entity_decode(implode("\n", $calls[1]), ENT_QUOTES));
    }

    public function test_imdb_ids_are_filled_in_after_a_show_is_added(): void
    {
        config(['services.tmdb.key' => 'header.payload.signature']);
        Http::fake([
            '*/tv/7/season/1/episode/1/external_ids' => Http::response(['imdb_id' => 'tt0001']),
            '*/tv/7/season/1/episode/2/external_ids' => Http::response(['imdb_id' => '"><script>']),
        ]);
        $seasons = [['season' => 1, 'episodes' => [['id' => 71, 'episode' => 1], ['id' => 72, 'episode' => 2]]]];
        $owner = User::factory()->create();
        $project = $this->project($owner, [
            'layers' => [[0 => [['ref' => ['tv', 7]]]]],
            'data' => ['tv' => [7 => ['id' => 7, 'type' => 'tv', 'title' => 'Show', 'seasons' => $seasons, 'imdb_pending' => true]]],
        ]);

        $editor = Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $project])->assertSee('wire:poll', false);
        Bus::fake();
        $editor->call('fillImdbIds');
        Bus::assertDispatchedAfterResponse(FetchImdbIds::class);
        (new FetchImdbIds('7', $seasons))->handle(app(TmdbService::class));

        $editor->call('fillImdbIds')->assertDontSee('wire:poll', false);
        $show = $project->fresh()->data['tv'][7];
        $this->assertFalse($show['imdb_pending']);
        $this->assertSame('tt0001', $show['seasons'][0]['episodes'][0]['imdb_id']);
        $this->assertNull($show['seasons'][0]['episodes'][1]['imdb_id']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer header.payload.signature') && ! str_contains($request->url(), 'api_key'));
    }

    public function test_a_failed_imdb_lookup_leaves_the_show_waiting(): void
    {
        config(['services.tmdb.key' => 'short-key']);
        Http::fake(['*' => Http::response([], 500)]);

        (new FetchImdbIds('7', [['season' => 1, 'episodes' => [['id' => 71, 'episode' => 1]]]]))->handle(app(TmdbService::class));

        $this->assertFalse(Cache::has(FetchImdbIds::cacheKey('7')));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api_key=short-key'));
    }

    public function test_deleting_an_account_deletes_its_schedules_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->project($user);
        $kept = $this->project($other);
        $kept->members()->attach($user->firebase_uid);

        $user->delete();

        $this->assertSame([$kept->id], Project::pluck('id')->all());
        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_password_reset_does_not_reveal_who_has_an_account(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors()->getSession()->get('status');
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHasNoErrors()->getSession()->get('status');

        $this->assertSame($known, $unknown);
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_a_mail_failure_does_not_reveal_who_has_an_account(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect()->assertSessionHas('status');
    }

    public function test_pages_send_security_headers(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }
}
