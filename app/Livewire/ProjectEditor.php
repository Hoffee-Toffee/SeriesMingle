<?php

namespace App\Livewire;

use App\Jobs\FetchImdbIds;
use App\Models\Project;
use App\Services\GoogleBooksService;
use App\Services\ScheduleGeneratorService;
use App\Services\TmdbService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProjectEditor extends Component
{
    private const MAX_LAYERS = 50;

    private const MAX_ENTRIES_PER_LAYER = 500;

    private const SEARCHES_PER_MINUTE = 60;

    #[Locked]
    public Project $project;

    public string $title = '';

    public string $description = '';

    #[Locked]
    public array $layers = [];

    #[Locked]
    public array $titles = [];

    #[Locked]
    public array $mediaData = [];

    #[Locked]
    public ?string $bookmark = null;

    #[Locked]
    public string $spaceMultiParters = 'normal';

    #[Locked]
    public float|int $streak = 0;

    #[Locked]
    public float|int $goal = 0;

    #[Locked]
    public ?float $streakDuration = null;

    #[Locked]
    public ?int $streaksPerSession = null;

    #[Locked]
    public ?float $sessionDuration = null;

    #[Locked]
    public bool $showStreaks = true;

    #[Locked]
    public bool $groupStreaks = false;

    public string $searchQuery = '';

    #[Locked]
    public string $searchTab = 'tv-movies';

    #[Locked]
    public array $searchResults = [];

    #[Locked]
    public ?string $searchError = null;

    #[Locked]
    public ?string $mediaRefreshError = null;

    #[Locked]
    public ?int $activeTargetLayer = null;

    /**
     * Shown when an edit is attempted while a bookmark exists: completed content must be removed first,
     * because edits would otherwise shift entry positions out from under the bookmark.
     */
    #[Locked]
    public bool $showRipplePopup = false;

    /**
     * The schedule's last_modified as this page knows it, to notice edits made elsewhere.
     */
    #[Locked]
    public ?int $knownVersion = null;

    /**
     * Shows an edit was refused because the schedule had changed elsewhere.
     */
    #[Locked]
    public bool $reloadedElsewhere = false;

    public function mount(Project $project)
    {
        $this->project = $project;
        $this->authorizeProjectAccess();
        $this->loadFromProject();
    }

    public function hydrate(): void
    {
        $this->authorizeProjectAccess();
        $this->reloadedElsewhere = false;
    }

    private function loadFromProject(): void
    {
        $project = $this->project;
        $this->knownVersion = $project->last_modified;
        $this->title = $project->title ?: 'Untitled Schedule';
        $this->description = $project->description ?: 'No Description';
        $this->layers = $this->mapStoredLayers($project->layers ?? []) ?: [[]];
        $this->titles = $project->titles ?? [];
        $this->mediaData = $project->data ?? [];
        $this->bookmark = $project->bookmark;

        $mp = $project->space_multi_parters ?? 'normal';
        $this->spaceMultiParters = match ($mp) {
            'closer' => 'closer',
            'consecutive', 'consec' => 'consec',
            default => 'normal',
        };

        $this->streak = (float) ($project->streak_duration ?? 0);
        if ($this->streak > 0) {
            $this->goal = (int) ($project->streaks_per_session ?? 0);
        } else {
            $this->goal = (float) ($project->session_duration ?? 0);
        }

        $this->streakDuration = $project->streak_duration;
        $this->streaksPerSession = $project->streaks_per_session;
        $this->sessionDuration = $project->session_duration;
        $this->showStreaks = $project->show_streaks ?? true;
        $this->groupStreaks = $project->group_streaks ?? false;
    }

    public function updatedSearchQuery(): void
    {
        $this->authorizeProjectAccess();

        $this->searchForCurrentTab();
    }

    public function openAddEntryModal(int $layerIndex): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);

        $this->activeTargetLayer = $layerIndex;
        $this->searchQuery = '';
        $this->searchTab = 'tv-movies';
        $this->searchResults = [];
        $this->searchError = null;
    }

    public function closeAddEntryModal(): void
    {
        $this->authorizeProjectAccess();
        $this->activeTargetLayer = null;
        $this->searchQuery = '';
        $this->searchTab = 'tv-movies';
        $this->searchResults = [];
        $this->searchError = null;
    }

    public function setSearchTab(string $tab): void
    {
        $this->authorizeProjectAccess();
        abort_unless(in_array($tab, ['tv-movies', 'books', 'other'], true), 404);

        $this->searchTab = $tab;
        $this->searchError = null;
        $this->searchResults = [];

        if ($tab !== 'other' && mb_strlen($this->searchQuery) >= 3) {
            $this->searchForCurrentTab();
        }
    }

    public function searchNow(): void
    {
        $this->authorizeProjectAccess();

        if ($this->searchResults !== [] && $this->searchError === null) {
            return;
        }

        $this->searchForCurrentTab();
    }

    private function searchForCurrentTab(): void
    {
        $this->searchError = null;
        $this->searchResults = [];
        abort_unless(in_array($this->searchTab, ['tv-movies', 'books', 'other'], true), 404);

        if ($this->searchTab === 'other' || mb_strlen($this->searchQuery) < 3) {
            return;
        }

        if (! $this->withinMediaLimit()) {
            $this->searchError = 'Too many searches. Please wait a minute.';

            return;
        }

        $query = mb_substr($this->searchQuery, 0, 200);

        try {
            if ($this->searchTab === 'books') {
                $this->searchResults = app(GoogleBooksService::class)->search($query);

                foreach ($this->searchResults as &$book) {
                    $book['image'] = $book['thumbnail'] ?: 'https://via.placeholder.com/80';
                }
                unset($book);

                return;
            }

            $this->searchResults = collect(app(TmdbService::class)->search($query))
                ->filter(fn (array $result) => in_array($result['media_type'] ?? null, ['tv', 'movie'], true))
                ->map(function (array $result): array {
                    $result['title'] = $result['title'] ?? $result['name'] ?? '';
                    $result['image'] = isset($result['poster_path'])
                        ? 'https://image.tmdb.org/t/p/w200'.$result['poster_path']
                        : 'https://placehold.co/200x300?text=No+Image+Available';

                    return $result;
                })
                ->values()
                ->all();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            $this->searchError = $this->searchTab === 'books'
                ? "Book search isn't available right now. You can add the book as a custom entry, under Other."
                : 'Search failed.';
        }
    }

    public function addLayer()
    {
        $this->authorizeProjectAccess();
        if ($this->blockedByBookmark()) {
            return;
        }

        abort_if(count($this->layers) >= self::MAX_LAYERS, 422, 'This schedule has as many layers as it can hold.');

        $this->layers[] = [];
        $this->titles[] = null;
        $this->save();
    }

    public function updateLayerTitle(int $index, string $title): void
    {
        $this->authorizeProjectAccess();
        abort_unless(array_key_exists($index, $this->layers), 404);

        for ($i = count($this->titles); $i < $index; $i++) {
            $this->titles[$i] = null;
        }

        $title = mb_substr(trim($title), 0, 255);
        $this->titles[$index] = $title !== '' ? $title : null;
        $this->save();
    }

    /**
     * Ask the user to remove completed content before an edit, as the original editor did.
     */
    public function requestRippleConfirmation(): void
    {
        $this->authorizeProjectAccess();
        $this->showRipplePopup = $this->bookmark !== null;
    }

    public function dismissRipplePopup(): void
    {
        $this->authorizeProjectAccess();
        $this->showRipplePopup = false;
    }

    public function removeLayer(int $index)
    {
        $this->authorizeProjectAccess();
        abort_unless(array_key_exists($index, $this->layers), 404);
        if ($this->blockedByBookmark()) {
            return;
        }

        array_splice($this->layers, $index, 1);
        array_splice($this->titles, $index, 1);
        $this->save();
    }

    public function removeEntry(int $layerIndex, int $entryIndex): void
    {
        $this->authorizeProjectAccess();
        abort_unless(
            is_array($this->layers[$layerIndex] ?? null)
                && array_key_exists($entryIndex, $this->layers[$layerIndex]),
            404,
        );
        if ($this->blockedByBookmark()) {
            return;
        }

        array_splice($this->layers[$layerIndex], $entryIndex, 1);
        $this->save();
    }

    public function moveEntry(string $entryKey, int $position, int $targetLayer): void
    {
        $this->authorizeProjectAccess();

        if (! preg_match('/^(0|[1-9]\d*)-(0|[1-9]\d*)$/D', $entryKey, $matches)) {
            abort(404);
        }

        $sourceLayer = (int) $matches[1];
        $sourceIndex = (int) $matches[2];

        abort_unless(
            is_array($this->layers[$sourceLayer] ?? null)
                && array_key_exists($sourceIndex, $this->layers[$sourceLayer])
                && is_array($this->layers[$targetLayer] ?? null)
                && ($sourceLayer === $targetLayer || $this->layers[$targetLayer] !== [])
                && $position >= 0
                && $position <= ($sourceLayer === $targetLayer
                    ? count($this->layers[$targetLayer]) - 1
                    : count($this->layers[$targetLayer])),
            404,
        );
        if ($this->blockedByBookmark()) {
            return;
        }

        $entry = $this->layers[$sourceLayer][$sourceIndex];
        array_splice($this->layers[$sourceLayer], $sourceIndex, 1);
        array_splice($this->layers[$targetLayer], $position, 0, [$entry]);

        $this->save();
    }

    public function addCustomEntry(int $layerIndex): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);

        $customEntries = $this->mediaData['custom'] ?? [];
        abort_unless(is_array($customEntries), 422, 'Custom media data is invalid.');

        $customId = collect(array_keys($customEntries))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->max() + 1;

        $this->mediaData['custom'][$customId] = [
            'id' => $customId,
            'type' => 'custom',
            'title' => 'Custom Entry',
            'repeat' => 5,
            'offset' => 0,
            'term' => 'Part',
            'runtime' => 30,
        ];
        $this->abortIfLayerFull($layerIndex);
        $this->layers[$layerIndex][] = ['ref' => ['custom', $customId]];

        $this->closeAddEntryModal();
        $this->save();
    }

    public function addBarrier(int $layerIndex): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);

        $this->abortIfLayerFull($layerIndex);
        $this->layers[$layerIndex][] = ['barrier' => 0];
        $this->closeAddEntryModal();
        $this->save();
    }

    public function updateBarrier(int $layerIndex, int $entryIndex, string $value): void
    {
        $this->authorizeProjectAccess();
        $entry = $this->layers[$layerIndex][$entryIndex] ?? null;
        abort_unless(is_array($entry) && array_key_exists('barrier', $entry), 404);
        abort_unless($value === '' || is_numeric($value), 422, 'Enter a percentage.');
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->layers[$layerIndex][$entryIndex]['barrier'] = max(0, min(100, (float) $value));
        $this->save();
    }

    public function updateTvRange(int $layerIndex, int $entryIndex, string $endpoint, string $value): void
    {
        $this->authorizeProjectAccess();
        abort_unless(in_array($endpoint, ['start', 'end'], true), 404);
        if ($this->blockedByBookmark()) {
            return;
        }

        $entry = $this->layers[$layerIndex][$entryIndex] ?? null;
        abort_unless(
            is_array($entry)
                && is_array($entry['ref'] ?? null)
                && ($entry['ref'][0] ?? null) === 'tv'
                && isset($entry['ref'][1]),
            404,
        );
        abort_unless(preg_match('/^(\d+):(\d+)$/', $value, $matches) === 1, 422, 'Select a valid episode.');

        $show = $this->mediaData['tv'][$entry['ref'][1]] ?? null;
        abort_unless(is_array($show) && is_array($show['seasons'] ?? null), 404);

        $seasonNumber = (int) $matches[1];
        $episodeNumber = (int) $matches[2];
        $episodeExists = collect($show['seasons'])->contains(
            fn (array $season) => (int) ($season['season'] ?? 0) === $seasonNumber
                && collect($season['episodes'] ?? [])->contains(
                    fn (array $episode) => (int) ($episode['episode'] ?? 0) === $episodeNumber,
                ),
        );
        abort_unless($episodeExists, 422, 'Select an episode from this show.');

        $this->layers[$layerIndex][$entryIndex][$endpoint] = $value;
        $this->save();
    }

    public function updateCustomSetting(int $layerIndex, int $entryIndex, string $setting, string $value): void
    {
        $this->authorizeProjectAccess();
        $entry = $this->layers[$layerIndex][$entryIndex] ?? null;
        abort_unless(is_array($entry) && isset($entry['ref'][0], $entry['ref'][1]), 404);
        abort_unless($entry['ref'][0] === 'custom', 404);

        $customId = $entry['ref'][1];
        abort_unless(is_array($this->mediaData['custom'][$customId] ?? null), 404);
        if ($this->blockedByBookmark()) {
            return;
        }

        if ($setting === 'term') {
            $this->mediaData['custom'][$customId]['term'] = mb_substr(trim($value), 0, 100)
                ?: ($this->mediaData['custom'][$customId]['term'] ?? 'Part');
        } else {
            abort_unless(in_array($setting, ['repeat', 'offset', 'runtime'], true), 404);
            $defaults = ['repeat' => 1, 'offset' => 0, 'runtime' => 30];
            $value = $value === '' ? (string) $defaults[$setting] : $value;
            abort_unless(filter_var($value, FILTER_VALIDATE_INT) !== false, 422, 'Enter a whole number.');

            $minimum = $setting === 'offset' ? 0 : 1;
            $maximum = $setting === 'repeat' ? ScheduleGeneratorService::MAX_REPEAT : 10000;
            $this->mediaData['custom'][$customId][$setting] = min(max((int) $value, $minimum), $maximum);
        }

        $this->save();
    }

    public function updateEntryTitle(int $layerIndex, int $entryIndex, string $title): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);

        $entry = $this->layers[$layerIndex][$entryIndex] ?? null;
        abort_unless(is_array($entry) && isset($entry['ref']) && is_array($entry['ref']), 404);
        abort_unless(count($entry['ref']) === 2, 404);

        [$type, $id] = $entry['ref'];
        abort_unless(
            is_string($type)
                && in_array($type, ['tv', 'movie', 'book', 'custom'], true)
                && (is_int($id) || is_string($id)),
            404,
        );

        abort_unless(is_array($this->mediaData[$type] ?? null), 404);
        abort_unless(is_array($this->mediaData[$type][$id] ?? null), 404);

        $title = mb_substr(trim($title), 0, 255);

        if ($type === 'custom') {
            $this->mediaData[$type][$id]['title'] = trim($title) ?: 'Custom Set';
        } else {
            $this->mediaData[$type][$id]['userTitle'] = trim($title) ?: null;
        }

        $this->save();
    }

    public function refreshMedia(int $layerIndex, int $entryIndex): void
    {
        $this->authorizeProjectAccess();

        $entry = $this->layers[$layerIndex][$entryIndex] ?? null;
        abort_unless(
            is_array($entry)
                && is_array($entry['ref'] ?? null)
                && count($entry['ref']) === 2
                && in_array($entry['ref'][0], ['tv', 'movie'], true),
            404,
        );

        [$type, $id] = $entry['ref'];
        $mediaId = filter_var($id, FILTER_VALIDATE_INT);
        abort_unless($mediaId !== false && $mediaId > 0, 404);
        abort_unless(is_array($this->mediaData[$type][$mediaId] ?? null), 404);
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->mediaRefreshError = null;

        if (! $this->withinMediaLimit()) {
            $this->mediaRefreshError = 'Too many requests. Please wait a minute.';

            return;
        }

        try {
            $details = app(TmdbService::class)->fetchMedia($type, (string) $mediaId);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            $this->mediaRefreshError = 'Refresh failed.';

            return;
        }

        abort_if($details === [], 502, 'Media details could not be loaded.');

        $details['type'] = $type;
        $details['id'] = $mediaId;
        if (array_key_exists('userTitle', $this->mediaData[$type][$mediaId])) {
            $details['userTitle'] = $this->mediaData[$type][$mediaId]['userTitle'];
        }

        $this->mediaData[$type][$mediaId] = $details;
        $this->save();
    }

    public function selectMediaForLayer(int $layerIndex, string $type, int $id)
    {
        $this->authorizeProjectAccess();
        abort_unless(array_key_exists($layerIndex, $this->layers), 404);
        abort_unless(in_array($type, ['tv', 'movie'], true) && $id > 0, 404);

        if (! $this->withinMediaLimit()) {
            $this->searchError = 'Too many requests. Please wait a minute.';

            return;
        }

        try {
            $details = app(TmdbService::class)->fetchMedia($type, (string) $id);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            $this->searchError = 'Its details could not be loaded. Please try again.';

            return;
        }

        abort_if($details === [], 502, 'Media details could not be loaded.');
        abort_unless(
            ! array_key_exists($type, $this->mediaData) || is_array($this->mediaData[$type]),
            422,
            'Media data is invalid.',
        );

        $details['type'] = $type;
        $details['id'] = $id;
        $this->mediaData[$type][$id] = $details;
        $this->abortIfLayerFull($layerIndex);
        $this->layers[$layerIndex][] = ['ref' => [$type, $id]];

        $this->searchQuery = '';
        $this->searchResults = [];
        $this->closeAddEntryModal();

        $this->save();
    }

    public function selectSearchResult(int $layerIndex, int $resultIndex): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);

        $result = $this->searchResults[$resultIndex] ?? null;
        abort_unless(is_array($result), 404);

        if ($this->searchTab === 'books') {
            $bookId = $result['id'] ?? null;
            abort_unless(is_string($bookId), 404);

            $this->selectBookForLayer($layerIndex, $bookId);

            return;
        }

        abort_unless($this->searchTab === 'tv-movies', 404);
        $type = $result['media_type'] ?? null;
        $id = filter_var($result['id'] ?? null, FILTER_VALIDATE_INT);
        abort_unless(in_array($type, ['tv', 'movie'], true) && $id !== false, 404);

        $this->selectMediaForLayer($layerIndex, $type, (int) $id);
    }

    public function selectBookForLayer(int $layerIndex, string $bookId): void
    {
        $this->authorizeProjectAccess();
        abort_unless(is_array($this->layers[$layerIndex] ?? null), 404);
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,128}$/', $bookId) === 1, 404);

        $result = collect($this->searchResults)
            ->first(fn (array $item) => ($item['id'] ?? null) === $bookId && ($item['media_type'] ?? null) === 'book');
        abort_unless(is_array($result), 404);
        abort_unless($this->searchTab === 'books', 404);
        abort_unless(is_string($result['title'] ?? null) && trim($result['title']) !== '', 404);
        abort_unless(
            ! array_key_exists('book', $this->mediaData) || is_array($this->mediaData['book']),
            422,
            'Book data is invalid.',
        );

        $book = [
            'ref' => ['book', $bookId],
            'id' => $bookId,
            'type' => 'book',
            'title' => $result['title'],
            'description' => $result['description'] ?? '',
            'authors' => $result['authors'] ?? [],
            'thumbnail' => $result['thumbnail'] ?: ($result['image'] ?? ''),
            'pageCount' => $result['pageCount'] ?? null,
            'categories' => $result['categories'] ?? [],
            'density' => $result['density'] ?? 250,
            'selfLink' => $result['selfLink'] ?? null,
            'year' => $result['year'] ?: ($result['publishedYear'] ?? ''),
        ];
        $this->mediaData['book'][$bookId] = $book;
        $this->abortIfLayerFull($layerIndex);
        $this->layers[$layerIndex][] = ['ref' => ['book', $bookId]];
        $this->closeAddEntryModal();

        $this->save();
    }

    public function toggleBookmark(?string $posId): void
    {
        $this->authorizeProjectAccess();
        abort_if($posId !== null && strlen($posId) > 200, 404);
        if ($this->bookmark === $posId) {
            $this->bookmark = null;
        } else {
            $this->bookmark = $posId;
        }
        $this->save();
    }

    public function setMpSpacing(string $spacing): void
    {
        $this->authorizeProjectAccess();
        if (in_array($spacing, ['normal', 'closer', 'consec'], true) && ! $this->blockedByBookmark()) {
            $this->spaceMultiParters = $spacing;
            $this->save();
        }
    }

    public function updateStreak($value): void
    {
        $this->authorizeProjectAccess();
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->streak = min(max(0, (float) $value), 25);
        $this->save();
    }

    public function updateGoal($value): void
    {
        $this->authorizeProjectAccess();
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->goal = min(max(0, (float) $value), 25);
        $this->save();
    }

    public function toggleShowStreaks(): void
    {
        $this->authorizeProjectAccess();
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->showStreaks = ! $this->showStreaks;
        $this->save();
    }

    public function toggleGroupStreaks(): void
    {
        $this->authorizeProjectAccess();
        if ($this->blockedByBookmark()) {
            return;
        }

        $this->groupStreaks = ! $this->groupStreaks;
        $this->save();
    }

    public function loadExample(): void
    {
        $this->authorizeProjectAccess();
        $path = base_path('client/files/example.json');
        if (! file_exists($path)) {
            return;
        }
        $example = json_decode(file_get_contents($path), true);
        if (! is_array($example)) {
            return;
        }

        $this->title = $example['title'] ?? 'Example Schedule';
        $this->description = $example['description'] ?? '';
        $this->layers = $this->mapStoredLayers($example['layers'] ?? []);
        $this->titles = $example['titles'] ?? [];
        $this->mediaData = $example['data'] ?? [];
        $this->bookmark = null;

        $mp = $example['mpSpacing'] ?? 'normal';
        $this->spaceMultiParters = in_array($mp, ['normal', 'closer', 'consec'], true) ? $mp : 'normal';

        $this->streak = (float) ($example['streak'] ?? 0);
        $this->goal = (float) ($example['goal'] ?? 0);
        $this->showStreaks = $example['showStreaks'] ?? true;
        $this->groupStreaks = $example['groupStreaks'] ?? false;

        $this->save();
    }

    public function clearSchedule(): void
    {
        $this->authorizeProjectAccess();
        $this->layers = [[]];
        $this->mediaData = [
            'tv' => [],
            'movie' => [],
            'custom' => [],
            'book' => [],
        ];
        $this->titles = [];
        $this->bookmark = null;
        $this->save();
    }

    public function removeWatched(): void
    {
        $this->authorizeProjectAccess();

        $scheduleData = app(ScheduleGeneratorService::class)->generate(
            $this->layers,
            $this->mediaData,
            $this->spaceMultiParters,
            $this->bookmark,
            $this->titles,
            (float) $this->streak,
            (int) $this->goal,
            $this->showStreaks,
            $this->groupStreaks,
        );

        $schedule = $scheduleData['schedule'];
        $seenProgress = [];

        for ($i = count($schedule) - 1; $i >= 0; $i--) {
            $entry = $schedule[$i];
            if (array_key_exists('barrier', $entry)) {
                continue;
            }
            $showId = $entry['show_id'] ?? $entry['id'] ?? null;
            $type = $entry['type'] ?? (isset($entry['show_id']) ? 'episode' : '');
            $id = ($entry['layer'] ?? 0).'-'.($entry['layer_id'] ?? 0).'-'.$type.'-'.$showId;

            if (empty($entry['show']) && ! isset($seenProgress[$id])) {
                $seenProgress[$id] = $entry;
            }
        }

        foreach ($seenProgress as $entry) {
            $l = $entry['layer'];
            $lid = $entry['layer_id'];
            $type = $entry['type'] ?? (isset($entry['show_id']) ? 'episode' : '');

            if ($type === 'movie' || $type === 'book') {
                unset($this->layers[$l][$lid]);
            } elseif ($type === 'episode' || isset($entry['show_id'])) {
                $show = $this->mediaData['tv'][$entry['show_id']] ?? null;
                if ($show && isset($show['seasons'])) {
                    $episodes = [];
                    foreach ($show['seasons'] as $season) {
                        foreach ($season['episodes'] ?? [] as $ep) {
                            $episodes[] = array_merge($ep, [
                                'pos' => $season['season'].':'.$ep['episode'],
                            ]);
                        }
                    }

                    $currentId = $entry['id'];
                    $currentPosIndex = null;
                    foreach ($episodes as $idx => $ep) {
                        if (($ep['id'] ?? null) == $currentId) {
                            $currentPosIndex = $idx;
                            break;
                        }
                    }

                    $currentEntryInLayer = $this->layers[$l][$lid] ?? [];
                    $endPos = $currentEntryInLayer['end'] ?? null;
                    $nextEpisode = ($currentPosIndex !== null && isset($episodes[$currentPosIndex + 1]))
                        ? $episodes[$currentPosIndex + 1]
                        : null;

                    if ($nextEpisode && $nextEpisode['pos'] !== $endPos) {
                        $this->layers[$l][$lid]['start'] = $nextEpisode['pos'];
                    } else {
                        unset($this->layers[$l][$lid]);
                    }
                }
            } elseif ($type === 'custom') {
                $customId = $entry['set'] ?? $entry['id'];
                $customData = $this->mediaData['custom'][$customId] ?? null;
                if ($customData) {
                    $customIndices = $scheduleData['colors']['custom'][$customId]['indices'] ?? [];
                    $posIndexInCustom = array_search($entry['posIndex'] ?? -1, $customIndices, true);
                    $newRepeat = ($customData['repeat'] ?? 1) - ($posIndexInCustom !== false ? $posIndexInCustom : 0) - 1;

                    if ($newRepeat > 0) {
                        $this->mediaData['custom'][$customId]['repeat'] = $newRepeat;
                        $this->mediaData['custom'][$customId]['offset'] = ($customData['repeat'] ?? 1) - $newRepeat + ($customData['offset'] ?? 0);
                    } else {
                        unset($this->layers[$l][$lid]);
                    }
                }
            }
        }

        // Re-index layers
        foreach ($this->layers as $lIdx => $lEntries) {
            $this->layers[$lIdx] = array_values($lEntries);
        }
        $this->bookmark = null;
        $this->showRipplePopup = false;
        $this->save();
    }

    public function save()
    {
        $this->authorizeProjectAccess();

        // Someone else, or another tab, has saved since: saving the whole schedule now would undo their work.
        if ($this->project->last_modified !== $this->knownVersion) {
            $this->loadFromProject();
            $this->reloadedElsewhere = true;

            return;
        }

        $this->title = trim($this->title) !== ''
            ? mb_substr(trim($this->title), 0, 255)
            : ($this->project->title ?: 'Untitled Schedule');
        $this->description = trim($this->description) !== ''
            ? mb_substr(trim($this->description), 0, 5000)
            : ($this->project->description ?: 'No Description');

        $streak = max(0, (float) $this->streak);
        $goal = max(0, (float) $this->goal);

        $this->streakDuration = $streak > 0 ? $streak : null;
        $this->streaksPerSession = $streak > 0 ? (int) $goal : null;
        $this->sessionDuration = $streak == 0 ? $goal : null;

        $this->project->update([
            'title' => $this->title,
            'description' => $this->description,
            'layers' => $this->mapEditorLayersToStorage($this->layers),
            'titles' => array_values($this->titles),
            'data' => $this->mediaData,
            'bookmark' => $this->bookmark,
            'space_multi_parters' => $this->spaceMultiParters,
            'streak_duration' => $this->streakDuration,
            'streaks_per_session' => $this->streaksPerSession,
            'session_duration' => $this->sessionDuration,
            'show_streaks' => $this->showStreaks,
            'group_streaks' => $this->groupStreaks,
            'last_modified' => max((int) (microtime(true) * 1000), $this->knownVersion + 1),
        ]);
        $this->knownVersion = $this->project->last_modified;
    }

    /**
     * A show is added without its episodes' IMDB ids, as they take a request each. The page asks for them here
     * while any show is waiting.
     */
    public function fillImdbIds(): void
    {
        $this->authorizeProjectAccess();
        $changed = false;

        foreach ($this->showsAwaitingImdbIds() as $showId) {
            $showId = (string) $showId;
            $imdbIds = Cache::get(FetchImdbIds::cacheKey($showId));

            if ($imdbIds === null) {
                // One attempt at a time, and no more than one every ten minutes if it keeps failing
                if (Cache::add('imdb-ids-asked:'.$showId, true, now()->addMinutes(10))) {
                    FetchImdbIds::dispatchAfterResponse($showId, $this->mediaData['tv'][$showId]['seasons'] ?? []);
                }

                continue;
            }

            foreach ($this->mediaData['tv'][$showId]['seasons'] ?? [] as $seasonIndex => $season) {
                foreach ($season['episodes'] ?? [] as $episodeIndex => $episode) {
                    $this->mediaData['tv'][$showId]['seasons'][$seasonIndex]['episodes'][$episodeIndex]['imdb_id']
                        = $imdbIds[$episode['id'] ?? ''] ?? $episode['imdb_id'] ?? null;
                }
            }

            $this->mediaData['tv'][$showId]['imdb_pending'] = false;
            $changed = true;
        }

        $changed ? $this->save() : $this->skipRender();
    }

    /**
     * @return array<int, int|string>
     */
    private function showsAwaitingImdbIds(): array
    {
        return collect($this->mediaData['tv'] ?? [])
            ->filter(fn (mixed $show): bool => is_array($show) && ($show['imdb_pending'] ?? false) === true)
            ->keys()
            ->all();
    }

    private function withinMediaLimit(): bool
    {
        return RateLimiter::attempt('media:'.Auth::id(), self::SEARCHES_PER_MINUTE, fn (): bool => true);
    }

    private function abortIfLayerFull(int $layerIndex): void
    {
        abort_if(
            count($this->layers[$layerIndex]) >= self::MAX_ENTRIES_PER_LAYER,
            422,
            'This layer has as many entries as it can hold.',
        );
    }

    /**
     * Edits that shift entry positions are refused while a bookmark exists; the user is
     * prompted to remove completed content first instead.
     */
    private function blockedByBookmark(): bool
    {
        if ($this->bookmark === null) {
            return false;
        }

        $this->showRipplePopup = true;

        return true;
    }

    private function authorizeProjectAccess(): void
    {
        $userIdentifier = Auth::user()->firebase_uid ?? (string) Auth::id();
        $ownsProject = $this->project->user_id === $userIdentifier;
        $isMember = $this->project->members()
            ->where('users.firebase_uid', $userIdentifier)
            ->exists();

        abort_unless($ownsProject || $isMember, 404);
    }

    private function mapStoredLayers(array $storedLayers): array
    {
        $layers = [];

        foreach (array_values($storedLayers) as $index => $layer) {
            if (! is_array($layer)) {
                $layers[] = [];

                continue;
            }

            $indexedEntries = $layer[$index] ?? null;
            $isStoredLayerWrapper = is_array($indexedEntries)
                && array_is_list($indexedEntries)
                && ! array_key_exists('ref', $indexedEntries)
                && ! array_key_exists('barrier', $indexedEntries);

            $layers[] = $isStoredLayerWrapper
                ? $indexedEntries
                : array_values($layer);
        }

        return $layers;
    }

    private function mapEditorLayersToStorage(array $layers): array
    {
        $storedLayers = [];

        foreach (array_values($layers) as $index => $layer) {
            $storedLayers[$index] = [
                $index => is_array($layer) ? array_values($layer) : [],
            ];
        }

        return $storedLayers;
    }

    public function render(ScheduleGeneratorService $scheduleGenerator)
    {
        $scheduleData = $scheduleGenerator->generate(
            $this->layers,
            $this->mediaData,
            $this->spaceMultiParters,
            $this->bookmark,
            $this->titles,
            (float) $this->streak,
            (float) $this->goal,
            $this->showStreaks,
            $this->groupStreaks,
        );

        return view('livewire.project-editor', [
            'scheduleData' => $scheduleData,
            'awaitingImdbIds' => $this->showsAwaitingImdbIds() !== [],
        ])->layout('layouts.app', ['page' => 'project'])->title($this->title.' | SeriesMingle');
    }
}
