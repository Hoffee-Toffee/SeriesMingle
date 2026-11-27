@if(array_key_exists('barrier', $entry))
    <div class="episode-marker barrier {{ !empty($entry['show']) ? '' : 'fade' }} {{ (($entry['layer'] ?? 0) % 2) ? 'odd' : '' }} {{ $entry['className'] ?? '' }}"
         style="height: calc(var(--scale) * 10px);
                margin-left: {{ (($entry['layer'] ?? 0) * 30) + (in_array($entry['className'] ?? '', ['join-l', 'join-lr'], true) ? 0 : 4) }}px;
                margin-top: calc(var(--scale) * 10px / 2);
                margin-bottom: calc(var(--scale) * 10px / 2);">
    </div>
@else
    @php
        $entryRuntime = (float) ($entry['runtime'] ?? $entry['average_run_time'] ?? 0);
        $layerIdx = $entry['layer'] ?? 0;
        $isBookmarked = $bookmark === $posId;
    @endphp
    <div class="episode-marker {{ isset($entry['part']) ? 'part' : '' }} {{ !empty($entry['premier']) ? 'premier' : '' }} {{ !empty($entry['finale']) ? 'finale' : '' }} {{ ($layerIdx % 2) ? 'odd' : '' }} {{ !empty($entry['show']) ? '' : 'fade' }} {{ $extraClass ?? '' }}"
         style="height: calc(var(--scale) * {{ max(10, $entryRuntime) }}px);
                margin-left: {{ ($layerIdx * 30) + 4 }}px;
                background-color: hwb({{ $entryColor }} 0% 25%);
                margin-top: calc(var(--scale) * {{ max(0, 30 - $entryRuntime) + 30 }}px / 2);
                margin-bottom: calc(var(--scale) * {{ max(0, 30 - $entryRuntime) + 30 }}px / 2);"
         @if($isBookmarked) id="bookmark" @endif
         data-id="{{ isset($entry['show_id']) ? 'tv/'.$entry['show_id'].'/'.$entry['season'].'/'.$entry['episode'] : (($entry['type'] ?? '') === 'movie' ? 'movie/'.$entry['id'] : '') }}"
         data-title="{{ $entry['show_title'] ?? $entry['title'] ?? '' }}">
        <div class="episode-detail {{ ($i % 2) ? 'odd' : '' }}"
             style="min-height: {{ $episodeDetailMinHeight }}px; max-height: calc(var(--scale) * {{ $episodeDetailMaxHeight }}px); width: calc(50% * var(--scale) - {{ $numberOfLayers }} * var(--layer-size) * var(--scale) - 5px);">
            <div style="min-height: {{ $innerMinHeight }}px; max-height: {{ $innerMaxHeight }};">
                <div class="top-bar">
                    <label for="bookmark-{{ $i }}" wire:click.prevent="toggleBookmark('{{ $posId }}')" wire:keydown.enter="toggleBookmark('{{ $posId }}')" role="button" tabindex="0">
                        <i class="fa-{{ $isBookmarked ? 'solid' : 'regular' }} fa-bookmark" aria-label="Bookmark this entry"></i>
                    </label>
                    <input type="checkbox" id="bookmark-{{ $i }}" {{ $isBookmarked ? 'checked' : '' }} />

                    @if(isset($entry['show_id']))
                        <span>{{ $colors['tv'][$entry['show_id']]['userTitle'] ?? $entry['show_title'] ?? '' }} (S{{ $entry['season'] }}E{{ sprintf('%02d', $entry['episode']) }})</span>
                    @elseif(($entry['type'] ?? '') === 'movie' && count($colors['movie'][$layerIdx]['indices'] ?? []) > 1)
                        @php
                            $mLayer = $colors['movie'][$layerIdx] ?? [];
                            $bLayer = $colors['book'][$layerIdx] ?? [];
                            $bothKinds = count($mLayer['indices'] ?? []) > 1 && count($bLayer['indices'] ?? []) > 1;
                            $mIndices = $mLayer['indices'] ?? [];
                            $mIndex = array_search($i, $mIndices, true);
                        @endphp
                        <span>{{ $mLayer['userTitle'] ?? $mLayer['title'] ?? '' }}{{ $bothKinds ? ' Movies' : '' }} ({{ ($mIndex !== false ? $mIndex : 0) + 1 }} of {{ count($mIndices) }})</span>
                    @elseif(($entry['type'] ?? '') === 'book' && count($colors['book'][$layerIdx]['indices'] ?? []) > 1)
                        @php
                            $mLayer = $colors['movie'][$layerIdx] ?? [];
                            $bLayer = $colors['book'][$layerIdx] ?? [];
                            $bothKinds = count($mLayer['indices'] ?? []) > 1 && count($bLayer['indices'] ?? []) > 1;
                            $bIndices = $bLayer['indices'] ?? [];
                            $bIndex = array_search($i, $bIndices, true);
                        @endphp
                        <span>{{ $bLayer['userTitle'] ?? $bLayer['title'] ?? '' }}{{ $bothKinds ? ' Books' : '' }} ({{ ($bIndex !== false ? $bIndex : 0) + 1 }} of {{ count($bIndices) }})</span>
                    @elseif(($entry['type'] ?? '') === 'custom' && (count($colors['custom'][$entry['set'] ?? $entry['id']]['indices'] ?? []) > 1 || ($entry['offset'] ?? 0) > 0))
                        @php
                            $cColor = $colors['custom'][$entry['set'] ?? $entry['id']] ?? [];
                        @endphp
                        <span>{{ $cColor['userTitle'] ?? $cColor['title'] ?? '' }}</span>
                    @endif

                    <span class="title">
                        @if(($entry['type'] ?? '') === 'custom')
                            @php
                                $cColor = $colors['custom'][$entry['set'] ?? $entry['id']] ?? [];
                                $cIndices = $cColor['indices'] ?? [];
                                $cIndex = array_search($i, $cIndices, true);
                            @endphp
                            @if(count($cIndices) > 1 || ($entry['offset'] ?? 0) > 0)
                                {{ $entry['term'] ?? 'Part' }} {{ ($cIndex !== false ? $cIndex : 0) + 1 + ($entry['offset'] ?? 0) }}
                            @else
                                {{ $cColor['userTitle'] ?? $cColor['title'] ?? ($entry['title'] ?? '') }}
                            @endif
                        @else
                            {{ ($entry['userTitle'] ?? null) ?: ($entry['title'] ?? '') }}
                        @endif

                        @if(!empty($entry['runtime']))
                            @php $rt = (int) $entry['runtime']; @endphp
                            <span class="spoiler">{{ $rt > 59 ? floor($rt / 60).'h' : '' }}{{ $rt > 59 && $rt % 60 ? ' ' : '' }}{{ $rt % 60 ? ($rt % 60).'m' : '' }}</span>
                        @endif

                        @if(($entry['type'] ?? '') === 'movie' && !empty($entry['id']))
                            <a class="spoiler" href="https://letterboxd.com/tmdb/{{ $entry['id'] }}/" target="_blank" rel="noreferrer" aria-label="View on Letterboxd" title="View on Letterboxd">
                                <img src="https://a.ltrbxd.com/logos/letterboxd-decal-dots-pos-rgb-500px.png" alt="Letterboxd Logo" />
                            </a>
                        @endif
                        @if(!empty($entry['imdb_id']))
                            <a class="spoiler" href="https://www.imdb.com/title/{{ $entry['imdb_id'] }}/" target="_blank" rel="noreferrer" aria-label="View on IMDb" title="View on IMDb">
                                <img src="{{ asset('react-mapped/assets/icons/imdb.png') }}" alt="IMDb Logo" />
                            </a>
                        @endif
                    </span>
                </div>
                <span class="spoiler episode-description">
                    @if(($entry['type'] ?? '') === 'custom')
                        @php
                            $cColor = $colors['custom'][$entry['set'] ?? $entry['id']] ?? [];
                            $cIndices = $cColor['indices'] ?? [];
                        @endphp
                        @if(count($cIndices) > 1 || ($entry['offset'] ?? 0) > 0)
                            From '{{ $cColor['userTitle'] ?? $cColor['title'] ?? '' }}', a custom entry
                        @else
                            A custom entry
                        @endif
                    @elseif(($entry['type'] ?? '') === 'book')
                        {{ ($entry['description'] ?? null) ?: 'No Description Available' }}
                    @else
                        {{ ($entry['overview'] ?? null) ?: 'No Description Available' }}
                    @endif
                </span>
            </div>
        </div>
    </div>
@endif
