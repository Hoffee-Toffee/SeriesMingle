{{-- Add-entry search dialog, mirroring client/components/SearchModal.tsx. Expects $index. --}}
@php
    $tabLabels = ['tv-movies' => 'TV / Movies', 'books' => 'Books', 'other' => 'Other'];
    $placeholderImage = 'https://placehold.co/200x300?text=No+Image+Available';
    $otherOptions = [
        ['action' => 'addBarrier', 'title' => 'Add Barrier', 'description' => 'Insert a barrier to split your schedule into sections.'],
        ['action' => 'addCustomEntry', 'title' => 'Add Custom Entry', 'description' => 'Create a custom entry for activities, events, or anything else.'],
    ];
@endphp
<div class="search-modal-overlay" role="dialog" aria-modal="true">
    <div class="search-modal">
        <div class="search-modal-header">
            <input class="search-input" type="text" wire:model.live.debounce.750ms="searchQuery" wire:keydown.enter="searchNow"
                placeholder="Search {{ $tabLabels[$searchTab] ?? 'TV / Movies' }}..." aria-label="Search {{ $tabLabels[$searchTab] ?? 'TV / Movies' }}"
                @disabled($searchTab === 'other') x-init="$nextTick(() => $el.focus())">
            <button type="button" class="close-btn" aria-label="Close" wire:click="closeAddEntryModal">&times;</button>
        </div>
        <div class="tabs">
            @foreach($tabLabels as $tabKey => $tabLabel)
                <button type="button" @class(['active' => $searchTab === $tabKey]) wire:click="setSearchTab('{{ $tabKey }}')">{{ $tabLabel }}</button>
            @endforeach
        </div>
        @if($searchError)
            <div class="error">{{ $searchError }}</div>
        @endif
        <div class="results">
            @if($searchTab !== 'other' && empty($searchResults))
                <div class="no-search-message">
                    <span wire:loading wire:target="searchQuery, setSearchTab, searchNow">Fetching results...</span>
                    <span wire:loading.remove wire:target="searchQuery, setSearchTab, searchNow">Type to search.</span>
                </div>
            @endif
            @if($searchTab === 'other')
                @foreach($otherOptions as $option)
                    <div class="result-item" wire:key="search-other-{{ $option['action'] }}" wire:click="{{ $option['action'] }}({{ $index }})">
                        <img src="{{ $placeholderImage }}" alt="{{ $option['title'] }}" style="background: #eee">
                        <div style="flex: 1">
                            <span style="font-weight: bold">{{ $option['title'] }}</span>
                            <div class="result-description" style="font-size: 0.95em; color: #666; margin-top: 0.2em">{{ $option['description'] }}</div>
                        </div>
                    </div>
                @endforeach
            @else
                @foreach($searchResults as $resultIndex => $result)
                    @php
                        $date = (string) ($result['release_date'] ?? $result['first_air_date'] ?? '');
                        $year = (string) (($result['year'] ?? '') ?: ($result['publishedYear'] ?? '') ?: substr($date, 0, 4));
                        $displayTitle = (string) ($result['title'] ?? '');
                        if ($searchTab === 'tv-movies') {
                            $typeLabel = ['tv' => 'TV', 'movie' => 'Movie'][$result['media_type'] ?? ''] ?? '';
                            $displayTitle .= $typeLabel !== ''
                                ? ' ('.$typeLabel.($year !== '' ? ', '.$year : '').')'
                                : ($year !== '' ? ' ('.$year.')' : '');
                        } elseif ($year !== '') {
                            $displayTitle .= ' ('.$year.')';
                        }
                        $descriptionText = ($result['overview'] ?? '') ?: ($result['description'] ?? '');
                    @endphp
                    <div class="result-item" wire:key="search-result-{{ $searchTab }}-{{ $resultIndex }}"
                        wire:click="selectSearchResult({{ $index }}, {{ $resultIndex }})"
                        wire:loading.class="search-result-loading" wire:target="selectSearchResult">
                        <img src="{{ ($result['image'] ?? '') ?: $placeholderImage }}" alt="{{ $result['title'] ?? '' }}" style="background: #eee">
                        <div style="flex: 1">
                            <span style="font-weight: bold">{{ $displayTitle }}</span>
                            @if($descriptionText !== '')
                                <div class="result-description" style="font-size: 0.95em; color: #666; margin-top: 0.2em">{{ $descriptionText }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>
