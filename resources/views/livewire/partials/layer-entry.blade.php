{{-- One entry in a layer, mirroring client/components/Entry.tsx. Expects $index, $entryIndex, $item, $mediaData, $hasBookmark. --}}
@php
    $entryKey = $index.'-'.$entryIndex;
    $handleAttributes = $hasBookmark
        ? 'wire:mousedown="requestRippleConfirmation"'
        : 'x-sort:handle';
@endphp
@if(array_key_exists('barrier', $item))
    <div class="barrier" wire:key="entry-{{ $entryKey }}" x-sort:item="'{{ $entryKey }}'">
        <span class="left-icons"><i class="handle fa-solid fa-grip-vertical" {!! $handleAttributes !!}></i></span>
        <span class="setting">
            <label for="barrier-{{ $entryKey }}">Position (Percentage):</label>
            <input id="barrier-{{ $entryKey }}" class="value" type="number" min="0" max="100" value="{{ (float) ($item['barrier'] ?? 0) }}"
                wire:change="updateBarrier({{ $index }}, {{ $entryIndex }}, $event.target.value)">
        </span>
        <span class="option">Barrier</span>
        <button type="button" aria-label="Remove barrier" wire:click="removeEntry({{ $index }}, {{ $entryIndex }})">&times;</button>
    </div>
@elseif(is_array($item['ref'] ?? null) && is_array(data_get($mediaData, ($item['ref'][0] ?? '').'.'.($item['ref'][1] ?? ''))))
    @php
        [$entryType, $entryId] = $item['ref'];
        $entryData = $mediaData[$entryType][$entryId];
        $entryTitle = ($entryData['userTitle'] ?? null) ?: ($entryData['title'] ?? '');
        $settings = [];

        if ($entryType === 'tv') {
            $seasons = is_array($entryData['seasons'] ?? null) ? $entryData['seasons'] : [];
            [$startSeason, $startEpisode] = array_pad(array_map('intval', explode(':', (string) ($item['start'] ?? ''))), 2, 0);
            [$endSeason, $endEpisode] = array_pad(array_map('intval', explode(':', (string) ($item['end'] ?? ''))), 2, 0);

            // Start options stop at the chosen end; end options begin at the chosen start.
            $hasStart = ! empty($item['start']);
            $hasEnd = ! empty($item['end']);
            $startOptions = collect($seasons)
                ->filter(fn (array $season) => ! $hasEnd || (int) $season['season'] <= $endSeason)
                ->map(fn (array $season) => [
                    'season' => $season['season'],
                    'episodes' => array_filter(
                        $season['episodes'] ?? [],
                        fn (array $episode) => ! $hasEnd || (int) $season['season'] !== $endSeason || (int) $episode['episode'] <= $endEpisode,
                    ),
                ]);
            $endOptions = collect($seasons)
                ->filter(fn (array $season) => ! $hasStart || (int) $season['season'] >= $startSeason)
                ->map(fn (array $season) => [
                    'season' => $season['season'],
                    'episodes' => array_filter(
                        $season['episodes'] ?? [],
                        fn (array $episode) => ! $hasStart || (int) $season['season'] !== $startSeason || (int) $episode['episode'] >= $startEpisode,
                    ),
                ]);

            $settings = [
                ['title' => 'Start', 'field' => 'start', 'options' => $startOptions],
                ['title' => 'End', 'field' => 'end', 'options' => $endOptions],
            ];
        } elseif ($entryType === 'custom') {
            $settings = [
                ['title' => 'Repeat', 'field' => 'repeat', 'value' => max((int) ($entryData['repeat'] ?? 1), 1), 'min' => 1],
                ['title' => 'Offset', 'field' => 'offset', 'value' => max((int) ($entryData['offset'] ?? 0), 0), 'min' => 0],
                ['title' => 'Term', 'field' => 'term', 'value' => $entryData['term'] ?? 'Part'],
                ['title' => 'Duration (mins)', 'field' => 'runtime', 'value' => max((int) (($entryData['runtime'] ?? 0) ?: 30), 1), 'min' => 1],
            ];
        }
    @endphp
    <div wire:key="entry-{{ $entryKey }}" x-sort:item="'{{ $entryKey }}'">
        <span class="left-icons">
            @if(in_array($entryType, ['tv', 'movie'], true))
                <i class="refetch-icon fa-solid fa-rotate" title="Refetch Media" role="button" tabindex="0"
                    wire:click="refreshMedia({{ $index }}, {{ $entryIndex }})"
                    wire:keydown.enter="refreshMedia({{ $index }}, {{ $entryIndex }})"
                    wire:loading.class="fa-spin" wire:target="refreshMedia({{ $index }}, {{ $entryIndex }})"></i>
            @endif
            <i class="handle fa-solid fa-grip-vertical" {!! $handleAttributes !!}></i>
        </span>
        @if($settings !== [])
            <span class="setting" x-data="{ setting: 0 }">
                @foreach($settings as $settingIndex => $setting)
                    <button type="button" class="setting-label" x-show="setting === {{ $settingIndex }}" @if($settingIndex) x-cloak @endif
                        x-on:click="setting = {{ ($settingIndex + 1) % count($settings) }}"><i class="fa-solid fa-sort"></i>{{ $setting['title'] }}:</button>
                @endforeach
                @foreach($settings as $settingIndex => $setting)
                    @if($entryType === 'tv')
                        <select x-show="setting === {{ $settingIndex }}" @if($settingIndex) x-cloak @endif
                            @if($hasBookmark) x-on:mousedown.prevent="$wire.requestRippleConfirmation()" @endif
                            wire:change="updateTvRange({{ $index }}, {{ $entryIndex }}, '{{ $setting['field'] }}', $event.target.value)">
                            @foreach($setting['options'] as $season)
                                <optgroup label="Season {{ $season['season'] }}">
                                    @foreach($season['episodes'] as $episode)
                                        @php($position = $season['season'].':'.$episode['episode'])
                                        <option value="{{ $position }}" @selected((string) ($item[$setting['field']] ?? '') === $position)>{{ 'S'.$season['season'].'E'.$episode['episode'].': '.($episode['title'] ?? '') }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    @else
                        <input class="value" type="{{ $setting['field'] === 'term' ? 'text' : 'number' }}"
                            @isset($setting['min']) min="{{ $setting['min'] }}" @endisset
                            value="{{ $setting['value'] }}" x-show="setting === {{ $settingIndex }}" @if($settingIndex) x-cloak @endif
                            wire:change="updateCustomSetting({{ $index }}, {{ $entryIndex }}, '{{ $setting['field'] }}', $event.target.value)">
                    @endif
                @endforeach
            </span>
        @endif
        <div class="option">
            <div contenteditable="true" data-tmdb-id="{{ $entryData['id'] ?? $entryId }}" data-tmdb-type="{{ $entryType }}"
                x-on:blur="if (! $el.innerText.trim()) { $el.innerText = @js($entryTitle) } else { $wire.updateEntryTitle({{ $index }}, {{ $entryIndex }}, $el.innerText) }">{{ $entryTitle }}</div>
        </div>
        <button type="button" aria-label="Remove entry" wire:click="removeEntry({{ $index }}, {{ $entryIndex }})">&times;</button>
    </div>
@endif
