@push('styles')
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/project.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/SearchModal.css') }}">
@endpush
@php
    $hasBookmark = $bookmark !== null;
    $hasSchedule = count($scheduleData['schedule'] ?? []) > 0;
    // SortableJS classes match the original dnd-kit ones: .outline marks the drop placeholder, .overlay the dragged copy.
    $sortConfig = "{ forceFallback: true, fallbackTolerance: 10, ghostClass: 'outline', fallbackClass: 'overlay' }";
@endphp
<div id="project">
    @include('components.react-mapped.nav-project')
    <main class="fadein">
        <div id="removeWatchedPopup" wire:ignore.self>
            <div>
                <p>Are you sure you want to remove all completed content?</p>
                <strong>This action cannot be undone.</strong>
                <button type="button" wire:click="removeWatched" onclick="document.getElementById('removeWatchedPopup').classList.remove('show')">Remove Completed</button>
                <button type="button" onclick="document.getElementById('removeWatchedPopup').classList.remove('show')">Cancel</button>
            </div>
        </div>
        <div id="clearSchedulePopup" wire:ignore.self>
            <div>
                <p>Are you sure you want to remove all layers?</p>
                <strong>This action cannot be undone.</strong>
                <button type="button" wire:click="clearSchedule" onclick="document.getElementById('clearSchedulePopup').classList.remove('show')">Clear Schedule</button>
                <button type="button" onclick="document.getElementById('clearSchedulePopup').classList.remove('show')">Cancel</button>
            </div>
        </div>
        <div id="rippleActionPopup" @class(['show' => $showRipplePopup])>
            <div>
                <p>Remove completed content to perform this action?</p>
                <strong>This action cannot be undone.</strong>
                <button type="button" wire:click="removeWatched">Remove Completed</button>
                <button type="button" wire:click="dismissRipplePopup">Cancel</button>
            </div>
        </div>

        @if($hasSchedule)
            <button type="button" onclick="if (navigator.share) { navigator.share({ title: 'My Watching Schedule', text: 'Check out my watching schedule on SeriesMingle!', url: window.location.origin + window.location.pathname }); } else { navigator.clipboard.writeText(window.location.origin + window.location.pathname); }">Share Schedule</button>
        @else
            <button type="button" wire:click="loadExample">Load Example</button>
        @endif

        <div id="project-details">
            <h2 class="setTitle showTitle" contenteditable="true"
                x-on:blur="if (! $el.innerText.trim()) { $el.innerText = @js($title) } else { $wire.title = $el.innerText; $wire.save() }">{{ $title }}</h2>
            <span class="setDescription" contenteditable="true"
                x-on:blur="if (! $el.innerText.trim()) { $el.innerText = @js($description) } else { $wire.description = $el.innerText; $wire.save() }">{{ $description }}</span>
        </div>
        @if($reloadedElsewhere)
            <p role="alert" style="color: var(--textSec); text-align: center">This schedule was changed somewhere else, so your last change wasn't saved. You're now looking at the latest version.</p>
        @endif
        @if($awaitingImdbIds)
            <span hidden wire:poll.10s="fillImdbIds"></span>
        @endif
        @if($mediaRefreshError)
            <p role="alert" style="color: var(--textSec); text-align: center">{{ $mediaRefreshError }}</p>
        @endif

        <fieldset id="layerContainer">
            {{-- Collapsed while a bookmark exists, as in the original editor. --}}
            <details @if(! $hasBookmark) open @endif wire:ignore.self>
                <summary x-on:click="if ($event.target.tagName === 'LEGEND') { $event.preventDefault(); $event.target.blur() }"><legend>Layers</legend></summary>
                @foreach($layers as $index => $layer)
                    <fieldset class="layer" id="layer-{{ $index }}" wire:key="layer-{{ $index }}">
                        <details open wire:ignore.self>
                            <summary x-on:click="if ($event.target.tagName !== 'SUMMARY') $event.preventDefault()"><legend>
                                <span contenteditable="true" @class(['placeholder' => blank($titles[$index] ?? null)])
                                    x-on:keydown.space.prevent="document.execCommand('insertText', false, ' ')"
                                    x-on:keyup.space.prevent
                                    x-on:blur="$wire.updateLayerTitle({{ $index }}, $el.innerText)">{{ ($titles[$index] ?? null) ?: 'Layer '.($index + 1) }}</span>
                            </legend></summary>
                            <div class="options"
                                @unless($hasBookmark)
                                    x-sort="$wire.moveEntry($item, $position, {{ $index }})"
                                    x-sort:group="project-entries"
                                    x-sort:config="{{ $sortConfig }}"
                                @endunless>
                                @foreach($layer as $entryIndex => $item)
                                    @continue(! is_array($item))
                                    @include('livewire.partials.layer-entry')
                                @endforeach
                                <button type="button" class="add-entry-btn" title="Add Entry" wire:click="openAddEntryModal({{ $index }})"><span>＋</span> Add Entry</button>
                            </div>
                            <button type="button" aria-label="Remove layer" wire:click="removeLayer({{ $index }})">&times;</button>
                            @if($activeTargetLayer === $index)
                                @include('livewire.partials.search-modal')
                            @endif
                        </details>
                    </fieldset>
                @endforeach
                <button type="button" wire:click="addLayer">New Layer</button>
            </details>
        </fieldset>

        @if($hasSchedule)
            <fieldset id="settings">
                <details wire:ignore.self>
                    <summary x-on:click="if ($event.target.tagName === 'LEGEND') { $event.preventDefault(); $event.target.blur() }"><legend>Settings</legend></summary>
                    <fieldset id="mp">
                        <legend>Space Multi-Parters</legend>
                        @foreach(['Normally' => 'normal', 'Closer' => 'closer', 'Consecutively' => 'consec'] as $optionLabel => $optionValue)
                            <div wire:key="mp-{{ $optionValue }}">
                                <input type="radio" id="mp-opt-{{ $loop->index }}" name="mp-opt-{{ $loop->index }}" value="{{ $optionValue }}"
                                    wire:click.prevent="setMpSpacing('{{ $optionValue }}')" @checked($spaceMultiParters === $optionValue)><label for="mp-opt-{{ $loop->index }}">{{ $optionLabel }}</label>
                            </div>
                        @endforeach
                        <br>
                        <span>{{ ['normal' => 'Normal', 'closer' => 'Less', 'consec' => 'No'][$spaceMultiParters] ?? 'Normal' }} spacing between episode parts and arcs</span>
                    </fieldset>
                    <fieldset id="streak">
                        <legend>Average Streak Duration (hours)</legend>
                        <input type="number" min="0" max="25" step="0.25" value="{{ $streak }}"
                            x-on:change="$wire.updateStreak($el.value).then(() => $el.value = $wire.streak)">
                    </fieldset>
                    <fieldset id="goal">
                        <legend>Average {{ $streak != 0 ? '# of Streaks per' : 'duration of each' }} Watch Session</legend>
                        <input type="number" min="0" max="25" step="{{ $streak != 0 ? '1' : '0.25' }}" value="{{ $goal }}"
                            x-on:change="$wire.updateGoal($el.value).then(() => $el.value = $wire.goal)">
                        @if($goal != 0)
                            @php
                                $uniqueMids = count(array_unique(array_map('strval', array_column($scheduleData['schedule'] ?? [], 'mid'))));
                            @endphp
                            <br><br>
                            @if($streak != 0)
                                <span>Making ~{{ round($uniqueMids / $goal) + 1 }} watch sessions</span>
                                <br>
                                <span>Each with an average length of {{ round(($scheduleData['totalSpan'] / ($uniqueMids / $goal) + 1) / 6) / 10 }} hours</span>
                            @else
                                <span>Making {{ round($scheduleData['totalSpan'] / ($goal * 60)) }} watch sessions</span>
                            @endif
                        @endif
                    </fieldset>
                    @if($streak != 0 && $goal != 0)
                        <fieldset id="sessionOptions">
                            <legend>Watch Session Options</legend>
                            <fieldset id="showStreaks">
                                <legend>Show Streaks</legend>
                                <input type="checkbox" @checked($showStreaks) wire:click.prevent="toggleShowStreaks">
                            </fieldset>
                            <fieldset id="groupStreaks">
                                <legend>Group Streaks</legend>
                                <input type="checkbox" @checked($groupStreaks) wire:click.prevent="toggleGroupStreaks">
                            </fieldset>
                        </fieldset>
                    @endif
                </details>
            </fieldset>
            <fieldset id="stats">
                <details wire:ignore.self>
                    <summary x-on:click="if ($event.target.tagName === 'LEGEND') { $event.preventDefault(); $event.target.blur() }"><legend>Statistics</legend></summary>
                    <fieldset>
                        <legend>Progress</legend>
                        @php
                            $seenMinutes = (int) round($scheduleData['seenSpan'] ?? 0);
                            $totalMinutes = (int) round($scheduleData['totalSpan'] ?? 0);
                            $formatDuration = function (int $minutes): string {
                                $hours = intdiv($minutes, 60);
                                $remainder = $minutes % 60;
                                $parts = [];
                                if ($hours) {
                                    $parts[] = '<span class="yellow">'.$hours.'</span> '.($hours > 1 ? 'hours' : 'hour');
                                }
                                if ($remainder) {
                                    $parts[] = '<span class="yellow">'.$remainder.'</span> '.($remainder > 1 ? 'minutes' : 'minute');
                                }

                                return implode(' and ', $parts);
                            };
                            $percentage = $totalMinutes > 0 ? round($seenMinutes / $totalMinutes * 100, 2) : 0;
                            $seenText = $formatDuration($seenMinutes);
                            $totalText = $formatDuration($totalMinutes);
                        @endphp
                        <span>{!! $seenText !== '' ? $seenText.' ' : '' !!}completed ({{ $percentage }}%) out of {!! $totalText !== '' ? $totalText : '0 minutes' !!}.</span>
                    </fieldset>
                </details>
            </fieldset>
            @include('components.react-mapped.schedule', ['scheduleData' => $scheduleData])
        @endif
    </main>
</div>

@script
<script>
    // Like the original editor, scroll the timeline to the bookmark on load and whenever it changes.
    const scrollToBookmark = () => {
        const bookmarkMarker = document.getElementById('bookmark');
        if (bookmarkMarker) {
            document.getElementById('timelineContainer')?.scroll({ top: bookmarkMarker.offsetTop - 5, left: 0, behavior: 'smooth' });
        }
    };

    requestAnimationFrame(scrollToBookmark);
    $wire.$watch('bookmark', () => setTimeout(scrollToBookmark, 50));
</script>
@endscript
