<?php

namespace Tests\Feature;

use App\Livewire\ProjectEditor;
use App\Models\Project;
use App\Models\User;
use App\Services\ScheduleGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_generator_service_generates_valid_schedule_for_example_data(): void
    {
        $path = base_path('client/files/example.json');
        $this->assertFileExists($path);

        $example = json_decode(file_get_contents($path), true);
        $generator = app(ScheduleGeneratorService::class);

        $result = $generator->generate(
            $example['layers'],
            $example['data'],
            'normal',
            null,
            $example['titles'],
            0,
            0,
            true,
            false
        );

        $this->assertNotEmpty($result['schedule']);
        $this->assertGreaterThan(0, $result['totalSpan']);
        $this->assertSame(0.0, $result['seenSpan']);
        $this->assertSame(3, $result['numberOfLayers']);
        $this->assertNotEmpty($result['colors']['tv']);
        $this->assertNotEmpty($result['colors']['movie']);
        $this->assertNotEmpty($result['keySet']);
    }

    public function test_schedule_generator_handles_custom_entries_and_barriers(): void
    {
        $generator = app(ScheduleGeneratorService::class);

        $layers = [
            [
                ['ref' => ['custom', 1]],
                ['barrier' => 50],
            ],
        ];

        $data = [
            'custom' => [
                1 => [
                    'id' => 1,
                    'type' => 'custom',
                    'title' => 'Daily Workout',
                    'repeat' => 3,
                    'offset' => 1,
                    'term' => 'Session',
                    'runtime' => 45,
                ],
            ],
            'tv' => [],
            'movie' => [],
            'book' => [],
        ];

        $result = $generator->generate($layers, $data);

        $this->assertCount(4, $result['schedule']); // 3 custom parts + 1 barrier
        $this->assertSame(135.0, $result['totalSpan']); // 3 * 45
        $this->assertSame('Daily Workout', $result['colors']['custom'][1]['title']);
    }

    public function test_project_editor_load_example_populates_schedule_and_renders_timeline(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'test-schedule-owner-uid']);
        $project = Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Empty project',
            'description' => '',
            'layers' => [],
            'data' => [],
        ]);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->assertSee('Load Example')
            ->call('loadExample')
            ->assertSet('title', 'Example Schedule')
            ->assertSee('id="timelineContainer"', false)
            ->assertSee('id="scheduleVisualization"', false)
            ->assertSee('id="key"', false)
            ->assertSee('Clear Schedule');

        $project->refresh();
        $this->assertSame('Example Schedule', $project->title);
        $this->assertNotEmpty($project->layers);
        $this->assertNotEmpty($project->data);
    }

    public function test_project_editor_can_toggle_bookmark_and_clear_schedule(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'test-bookmark-owner-uid']);
        $project = Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Bookmark test project',
            'description' => '',
            'layers' => [],
            'data' => [],
        ]);

        $test = Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('loadExample');

        // Toggle bookmark on first entry (Breaking Bad pilot)
        $posId = '0-0-62085';
        $test->call('toggleBookmark', $posId)
            ->assertSet('bookmark', $posId)
            ->assertSee('id="bookmark"', false);

        $project->refresh();
        $this->assertSame($posId, $project->bookmark);

        // Toggle off
        $test->call('toggleBookmark', $posId)
            ->assertSet('bookmark', null)
            ->assertDontSee('id="bookmark"', false);

        $project->refresh();
        $this->assertNull($project->bookmark);

        // Test clearSchedule
        $test->call('clearSchedule')
            ->assertSet('layers', [[]])
            ->assertSet('bookmark', null);

        $project->refresh();
        $this->assertSame([0 => [0 => []]], $project->layers);
    }

    public function test_project_editor_can_update_schedule_settings(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'test-settings-owner-uid']);
        $project = Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Settings test project',
            'description' => '',
            'layers' => [],
            'data' => [],
        ]);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('setMpSpacing', 'closer')
            ->assertSet('spaceMultiParters', 'closer')
            ->call('updateStreak', 2.5)
            ->assertSet('streak', 2.5)
            ->call('updateGoal', 4)
            ->assertSet('goal', 4.0)
            ->call('toggleShowStreaks')
            ->assertSet('showStreaks', false)
            ->call('toggleGroupStreaks')
            ->assertSet('groupStreaks', true);

        $project->refresh();
        $this->assertSame('closer', $project->space_multi_parters);
        $this->assertSame(2.5, $project->streak_duration);
        $this->assertSame(4, $project->streaks_per_session);
        $this->assertFalse($project->show_streaks);
        $this->assertTrue($project->group_streaks);
    }

    public function test_home_page_renders_example_animation_script_and_containers(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('react-mapped/styles/project.css')
            ->assertSee('id="timelineContainer"', false)
            ->assertSee('data-id="main"', false)
            ->assertSee('data-id="bookmark"', false)
            ->assertSee('data-id="background"', false)
            ->assertSee('id="example-data"', false)
            ->assertSee('Breaking Bad Universe')
            ->assertSee('James Bond Films');
    }

    public function test_project_editor_refuses_layout_edits_while_bookmarked_until_completed_content_is_removed(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'ripple-owner-uid']);
        $project = $this->createMovieProject($owner, bookmark: '0-1');
        $component = Livewire::actingAs($owner)->test(ProjectEditor::class, ['project' => $project]);

        $component->call('addLayer')
            ->call('updateStreak', 2);

        $component->assertSet('showRipplePopup', true)
            ->assertSet('layers', [[['ref' => ['movie', 7]], ['ref' => ['movie', 8]]]])
            ->assertSet('streak', 0.0);
        $this->assertNull($project->fresh()->streak_duration);

        $component->call('removeWatched')
            ->call('addLayer');

        $component->assertSet('showRipplePopup', false)
            ->assertSet('bookmark', null)
            ->assertSet('layers', [[['ref' => ['movie', 8]]], []]);
    }

    public function test_custom_entries_added_from_the_search_dialog_appear_in_the_schedule(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'custom-schedule-owner-uid']);
        $project = Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Custom schedule',
            'layers' => [0 => [0 => []]],
            'data' => [],
        ]);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('addCustomEntry', 0)
            ->assertSee('id="scheduleVisualization"', false)
            ->assertSee("From 'Custom Entry', a custom entry", false);

        $this->assertSame(30, $project->fresh()->data['custom'][1]['runtime']);
    }

    public function test_barrier_positions_are_clamped_to_a_percentage(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'barrier-owner-uid']);
        $project = Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Barrier schedule',
            'layers' => [0 => [0 => [['barrier' => 0], ['barrier' => 0]]]],
            'data' => [],
        ]);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('updateBarrier', 0, 0, '150')
            ->call('updateBarrier', 0, 1, '-5')
            ->call('updateBarrier', 0, 1, 'not a number')
            ->assertStatus(422);

        $this->assertSame([0 => [0 => [['barrier' => 100], ['barrier' => 0]]]], $project->fresh()->layers);
    }

    public function test_session_duration_keeps_quarter_hour_precision(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'session-owner-uid']);
        $project = $this->createMovieProject($owner);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('updateGoal', '1.75');

        $this->assertSame(1.75, $project->fresh()->session_duration);
    }

    public function test_blank_layer_titles_fall_back_to_the_default_layer_name(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'layer-title-owner-uid']);
        $project = $this->createMovieProject($owner);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->call('updateLayerTitle', 0, '  ')
            ->assertSee('Layer 1');

        $this->assertSame([null], $project->fresh()->titles);
    }

    public function test_entries_without_an_overview_show_the_no_description_placeholder(): void
    {
        $owner = User::factory()->create(['firebase_uid' => 'overview-owner-uid']);
        $project = $this->createMovieProject($owner);

        Livewire::actingAs($owner)
            ->test(ProjectEditor::class, ['project' => $project])
            ->assertSee('No Description Available');
    }

    public function test_schedule_generator_falls_back_to_the_average_runtime_for_zero_runtime_episodes(): void
    {
        $data = [
            'tv' => [
                9 => [
                    'id' => 9,
                    'type' => 'tv',
                    'title' => 'Zero Runtime Show',
                    'episode_run_time' => 25,
                    'seasons' => [
                        ['season' => 1, 'episodes' => [['id' => 1, 'episode' => 1, 'title' => 'Pilot', 'runtime' => 0]]],
                    ],
                ],
            ],
        ];

        $result = app(ScheduleGeneratorService::class)->generate([[['ref' => ['tv', 9]]]], $data);

        $this->assertCount(1, $result['schedule']);
        $this->assertSame(25.0, $result['totalSpan']);
    }

    public function test_schedule_generator_places_zero_and_unset_barriers_at_the_end_of_the_schedule(): void
    {
        $generator = app(ScheduleGeneratorService::class);
        $data = ['movie' => [
            7 => ['id' => 7, 'type' => 'movie', 'title' => 'First', 'runtime' => 100],
            8 => ['id' => 8, 'type' => 'movie', 'title' => 'Second', 'runtime' => 100],
        ]];

        foreach ([0, null] as $percentage) {
            $result = $generator->generate([
                [['ref' => ['movie', 7]], ['ref' => ['movie', 8]]],
                [['ref' => ['movie', 7]], ['barrier' => $percentage], ['ref' => ['movie', 8]]],
            ], $data);
            $barrier = collect($result['schedule'])->first(fn (array $entry) => array_key_exists('barrier', $entry));

            $this->assertSame(400.0, $barrier['mid']);
        }
    }

    public function test_unknown_pages_render_the_styled_not_found_page(): void
    {
        $this->get('/definitely-not-a-page')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('id="nav-bar"', false);
    }

    private function createMovieProject(User $owner, ?string $bookmark = null): Project
    {
        return Project::create([
            'user_id' => $owner->firebase_uid,
            'title' => 'Movie schedule',
            'layers' => [0 => [0 => [['ref' => ['movie', 7]], ['ref' => ['movie', 8]]]]],
            'data' => ['movie' => [
                7 => ['id' => 7, 'type' => 'movie', 'title' => 'First', 'runtime' => 100, 'overview' => ''],
                8 => ['id' => 8, 'type' => 'movie', 'title' => 'Second', 'runtime' => 100, 'overview' => ''],
            ]],
            'bookmark' => $bookmark,
        ]);
    }

    public function test_schedule_generator_assigns_part_property_for_multi_episode_arcs(): void
    {
        $generator = app(ScheduleGeneratorService::class);

        $layers = [
            [
                ['ref' => ['tv', 1]],
            ],
        ];

        $data = [
            'tv' => [
                1 => [
                    'id' => 1,
                    'type' => 'tv',
                    'title' => 'Test Show',
                    'seasons' => [
                        [
                            'season' => 1,
                            'episodes' => [
                                ['id' => 101, 'episode' => 1, 'title' => 'Pilot', 'runtime' => 45],
                                ['id' => 102, 'episode' => 2, 'title' => 'The Big Story (1)', 'runtime' => 45],
                                ['id' => 103, 'episode' => 3, 'title' => 'The Big Story (2)', 'runtime' => 45],
                                ['id' => 104, 'episode' => 4, 'title' => 'Finale', 'runtime' => 45],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $result = $generator->generate($layers, $data, 'normal', null, ['Layer 1']);

        $schedule = $result['schedule'];
        $this->assertCount(4, $schedule);

        // Pilot should be premier
        $this->assertTrue($schedule[0]['premier'] ?? false);
        $this->assertFalse(isset($schedule[0]['part']));

        // Multi-parter episodes should have 'part' set and formatted title
        $this->assertArrayHasKey('part', $schedule[1]);
        $this->assertSame(1, $schedule[1]['part']);
        $this->assertStringContainsString('(Part 1 of 2)', $schedule[1]['title']);

        $this->assertArrayHasKey('part', $schedule[2]);
        $this->assertSame(2, $schedule[2]['part']);
        $this->assertStringContainsString('(Part 2 of 2)', $schedule[2]['title']);

        // Finale should be finale
        $this->assertTrue($schedule[3]['finale'] ?? false);
    }
}
