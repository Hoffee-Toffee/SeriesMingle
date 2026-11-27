@props(['scheduleData'])

@php
    $schedule = $scheduleData['schedule'] ?? [];
    $colors = $scheduleData['colors'] ?? [];
    $keySet = $scheduleData['keySet'] ?? [];
    $numberOfLayers = $scheduleData['numberOfLayers'] ?? 1;
    $seenSpan = $scheduleData['seenSpan'] ?? 0;
    $totalSpan = $scheduleData['totalSpan'] ?? 0;
    $seenPercentage = $scheduleData['seenPercentage'] ?? 0;
    $bookmark = $scheduleData['bookmark'] ?? null;
    $titles = $scheduleData['titles'] ?? [];
    $streak = $scheduleData['streak'] ?? 0;
    $goal = $scheduleData['goal'] ?? 0;
    $showStreaks = $scheduleData['showStreaks'] ?? true;
    $groupStreaks = $scheduleData['groupStreaks'] ?? false;
    $streakEnds = $scheduleData['streakEnds'] ?? [];
    $sessionEnds = $scheduleData['sessionEnds'] ?? [];
    $minHeight = 30;
@endphp

<fieldset id="key">
    <legend>Key:</legend>
    @foreach($keySet as $color)
        @php
            $indices = $color['indices'] ?? [0];
            $colorHue = $color['color'] ?? 0;
            $colorTitle = count($indices) > 1
                ? ($color['userTitle'] ?: ($color['title'] ?? ''))
                : ($color['title'] ?? '');
            $colorWatched = $color['watched'] ?? 0;
            $colorSpan = $color['span'] ?? 0;
            $completedPct = $colorSpan > 0 ? round(($colorWatched / $colorSpan) * 100, 2) : 0;
        @endphp
        <span style="background-color: hwb({{ $colorHue }} 0% 25%);">
            <span>
                <span class="setTitle">{{ $colorTitle }}</span>
                <span class="setWatched">({{ $completedPct }}% completed)</span>
            </span>
        </span>
    @endforeach
</fieldset>

@if($bookmark)
    <button type="button" onclick="const b = document.getElementById('bookmark'); b && document.getElementById('timelineContainer')?.scroll({ top: b.offsetTop - 5, left: 0, behavior: 'smooth' })">
        Jump to Progress ({{ round($seenPercentage, 2) }}% completed)
    </button>
    <button type="button" onclick="document.getElementById('removeWatchedPopup')?.classList.add('show')">
        Remove Completed
    </button>
@endif

<button type="button" onclick="document.getElementById('clearSchedulePopup')?.classList.add('show')">
    Clear Schedule
</button>

<div id="timelineContainer">
    <div id="layerTitles">
        @for($j = 0; $j < $numberOfLayers; $j++)
            <span style="margin-left: calc({{ $j * 30 }}px + 2px * (2 - var(--scale)));">
                {{ $titles[$j] ?? '' }}
            </span>
        @endfor
    </div>

    <div id="scheduleVisualization">
        @foreach($schedule as $i => $entry)
            @if(isset($entry['episodes']) && is_array($entry['episodes']) && ($entry['type'] ?? '') === 'multiple')
                <div class="multiple" wire:key="entry-multiple-{{ $i }}">
                    @foreach($entry['episodes'] as $j => $episode)
                        @php
                            $subEntry = array_merge($entry, $episode);
                            $nextEntry = $entry['episodes'][$j + 1] ?? ($schedule[$i + 1] ?? null);
                            $entryRuntime = (float) ($subEntry['runtime'] ?? $subEntry['average_run_time'] ?? 0);
                            $nextRuntime = $nextEntry ? (float) ($nextEntry['runtime'] ?? $nextEntry['average_run_time'] ?? 0) : 0;
                            $episodeDetailMinHeight = max($minHeight, $entryRuntime) + 4;
                            $episodeDetailMaxHeight = max($minHeight, $entryRuntime) + ($nextEntry ? max($minHeight, $nextRuntime) : $minHeight) + 28;
                            $innerMinHeight = max($minHeight, $entryRuntime) - 2;
                            $innerMaxHeight = 'calc(var(--scale) * '.(max($minHeight, $entryRuntime) + 8).'px + var(--height-mult) * '. (($nextEntry ? max($minHeight, $nextRuntime) : 40) - 2) .'px)';

                            $entryColor = isset($subEntry['show_id'])
                                ? ($colors['tv'][$subEntry['show_id']]['color'] ?? 0)
                                : (($subEntry['type'] ?? '') === 'movie'
                                    ? ($colors['movie'][$subEntry['layer'] ?? 0]['color'] ?? 0)
                                    : (($subEntry['type'] ?? '') === 'book'
                                        ? ($colors['book'][$subEntry['layer'] ?? 0]['color'] ?? 0)
                                        : ($colors['custom'][$subEntry['set'] ?? $subEntry['id'] ?? 0]['color'] ?? 0)));
                            $posId = $subEntry['posId'] ?? "{$subEntry['layer']}-{$subEntry['layer_id']}-{$i}";
                        @endphp
                        @include('components.react-mapped.episode-item', [
                            'entry' => $subEntry,
                            'i' => $i,
                            'colors' => $colors,
                            'numberOfLayers' => $numberOfLayers,
                            'bookmark' => $bookmark,
                            'posId' => $posId,
                            'entryColor' => $entryColor,
                            'episodeDetailMinHeight' => $episodeDetailMinHeight,
                            'episodeDetailMaxHeight' => $episodeDetailMaxHeight,
                            'innerMinHeight' => $innerMinHeight,
                            'innerMaxHeight' => $innerMaxHeight,
                            'extraClass' => '',
                        ])
                    @endforeach
                </div>
            @else
                @php
                    $nextEntry = $schedule[$i + 1] ?? null;
                    $entryRuntime = (float) ($entry['runtime'] ?? $entry['average_run_time'] ?? 0);
                    $nextRuntime = $nextEntry ? (float) ($nextEntry['runtime'] ?? $nextEntry['average_run_time'] ?? 0) : 0;
                    $episodeDetailMinHeight = max($minHeight, $entryRuntime) + 4;
                    $episodeDetailMaxHeight = max($minHeight, $entryRuntime) + ($nextEntry ? max($minHeight, $nextRuntime) : $minHeight) + 28;
                    $innerMinHeight = max($minHeight, $entryRuntime) - 2;
                    $innerMaxHeight = 'calc(var(--scale) * '.(max($minHeight, $entryRuntime) + 8).'px + var(--height-mult) * '. (($nextEntry ? max($minHeight, $nextRuntime) : 40) - 2) .'px)';

                    $entryColor = isset($entry['show_id'])
                        ? ($colors['tv'][$entry['show_id']]['color'] ?? 0)
                        : (($entry['type'] ?? '') === 'movie'
                            ? ($colors['movie'][$entry['layer'] ?? 0]['color'] ?? 0)
                            : (($entry['type'] ?? '') === 'book'
                                ? ($colors['book'][$entry['layer'] ?? 0]['color'] ?? 0)
                                : ($colors['custom'][$entry['set'] ?? $entry['id'] ?? 0]['color'] ?? 0)));
                    $posId = $entry['posId'] ?? "{$entry['layer']}-{$entry['layer_id']}-{$i}";
                @endphp
                @include('components.react-mapped.episode-item', [
                    'entry' => $entry,
                    'i' => $i,
                    'colors' => $colors,
                    'numberOfLayers' => $numberOfLayers,
                    'bookmark' => $bookmark,
                    'posId' => $posId,
                    'entryColor' => $entryColor,
                    'episodeDetailMinHeight' => $episodeDetailMinHeight,
                    'episodeDetailMaxHeight' => $episodeDetailMaxHeight,
                    'innerMinHeight' => $innerMinHeight,
                    'innerMaxHeight' => $innerMaxHeight,
                    'extraClass' => '',
                ])
            @endif

            @if(in_array($i, $streakEnds, true) && !(! $showStreaks && $goal != 0 && ! in_array($i, $sessionEnds, true)))
                <span class="{{ in_array($i, $sessionEnds, true) ? 'sessionBound' : 'streakBound' }} {{ !empty($entry['show']) ? '' : 'fade' }}"></span>
            @endif
        @endforeach
    </div>
</div>
