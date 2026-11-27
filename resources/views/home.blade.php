<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SeriesMingle</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#0a2553">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/app.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/home.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/project.css') }}">
    <script
      src="https://kit.fontawesome.com/251912c541.js"
      crossorigin="anonymous"
    ></script>
</head>
<body>
@include('components.react-mapped.loading')
<div id="app">
    <div id="home">
        <header id="nav-bar"><a href="{{ route('home') }}" id="home-link" aria-label="Home Page"><img src="{{ asset('react-mapped/assets/icons/icon.png') }}" alt="SeriesMingle Logo" id="logo" /></a><input type="checkbox" id="nav-toggle" /><label for="nav-toggle" id="nav-toggle-label" aria-label="Toggle Navigation"><span></span><span></span><span></span></label><nav><a href="#about">About</a><a href="#contact">Contact</a>@auth<a href="{{ route('dashboard') }}">Dashboard</a>@else<a href="{{ route('login') }}">Login or Register</a>@endauth@auth<form method="POST" action="{{ route('logout') }}" class="react-mapped-logout">@csrf<button type="submit" class="react-mapped-logout-button">Logout</button></form>@endauth</nav></header>
        <main><span id="overlay"><a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="button"><h3>{{ auth()->check() ? 'Go to Dashboard' : 'Get Started' }}</h3></a><span class="scroll-indicator"><i class="fa fa-chevron-down" aria-hidden="true"></i></span></span><div id="about"><div class="content"><h1><span>Series</span><span>Mingle</span></h1><h2>Create your own TV and movie schedules.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="main"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div><div class="content"><h2>Bookmark your progress.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="bookmark"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div><div class="content"><h2>Use layers to watch sets of shows and movies in order.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="background"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div><div class="content"><h2>Choose starting points for shows to start where you left off.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="background"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div><div class="content"><h2>Share and edit your schedule with friends.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="background"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div><div class="content"><h2>Customize your schedule with advanced settings.</h2><div id="project" class="bg"><div id="timelineContainer" data-id="background"><div id="layerTitles"><span style="margin-left: calc(0px + 2px * (2 - var(--scale)))">Breaking Bad Universe</span><span style="margin-left: calc(30px + 2px * (2 - var(--scale)))">James Bond Films</span><span style="margin-left: calc(60px + 2px * (2 - var(--scale)))">'House'</span></div><div id="scheduleVisualization"></div></div></div></div></div><div id="contact"><div class="content"><h2>Contact</h2><div class="bg"><p>Send feedback and personal inquiries to <a href="mailto:contact&#64;seriesmingle.com">contact&#64;seriesmingle.com</a>.</p><p>Send bug reports, issues, and help requests to <a href="mailto:support&#64;seriesmingle.com">support&#64;seriesmingle.com</a>.</p></div></div></div><div><div class="content"><h2>Get started with SeriesMingle today!</h2><span id="overlay"><a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="button"><h3>{{ auth()->check() ? 'Go to Dashboard' : 'Get Started' }}</h3></a></span><footer><p><img src="{{ asset('react-mapped/assets/icons/tmdb.svg') }}" alt="TMDB logo" />This website uses <a href="https://www.themoviedb.org/about" target="_blank" rel="noreferrer">TMDB</a> and the <a href="https://www.themoviedb.org/documentation/api" target="_blank" rel="noreferrer">TMDB APIs</a> but is not endorsed, certified, or otherwise approved by TMDB.</p><p>&copy; <a href="https://github.com/Hoffee-Toffee" target="_blank" rel="noreferrer">Tristan Bulmer</a>, 2025.</p></footer></div></div></main>
    </div>
</div>

@if(!empty($exampleSchedule))
<script id="example-data" type="application/json">
{!! json_encode($exampleSchedule, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
</script>
<script>
(function() {
    const rawEl = document.getElementById('example-data');
    if (!rawEl) return;
    const rawData = JSON.parse(rawEl.textContent);
    const schedule = rawData.schedule || [];
    const colors = rawData.colors || {};
    const containers = document.querySelectorAll('#home #timelineContainer');
    if (!containers.length || !schedule.length) return;

    const scale = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--scale')) || 1;
    const numberOfLayers = 3;
    const minHeight = 30;
    const loopTime = 1000 * 60 * 60; // 1 hour

    function renderEntry(entry, i) {
        if (entry.barrier !== undefined) {
            return `
            <div class="episode-marker barrier ${(entry.layer % 2) ? 'odd' : ''} ${entry.className || ''}"
                 data-idx="${i}"
                 style="height: calc(var(--scale) * 10px);
                        margin-left: ${(entry.layer * 30) + (['join-l', 'join-lr'].includes(entry.className) ? 0 : 4)}px;
                        margin-top: calc(var(--scale) * 5px);
                        margin-bottom: calc(var(--scale) * 5px);">
            </div>`;
        }

        const next = schedule[i + 1];
        const rt = entry.runtime || entry.average_run_time || 0;
        const nextRt = next ? (next.runtime || next.average_run_time || 0) : 0;
        const dMinH = Math.max(minHeight, rt) + 4;
        const dMaxH = Math.max(minHeight, rt) + (next ? Math.max(minHeight, nextRt) : minHeight) + 28;
        const iMinH = Math.max(minHeight, rt) - 2;
        const iMaxH = `calc(var(--scale) * ${Math.max(minHeight, rt) + 8}px + var(--height-mult) * ${(next ? Math.max(minHeight, nextRt) : 40) - 2}px)`;

        const color = entry.show_id
            ? (colors.tv && colors.tv[entry.show_id] ? colors.tv[entry.show_id].color : 0)
            : (entry.type === 'movie' && colors.movie && colors.movie[entry.layer] ? colors.movie[entry.layer].color : 0);

        let subtitle = '';
        if (entry.show_id && colors.tv && colors.tv[entry.show_id]) {
            subtitle = `${colors.tv[entry.show_id].userTitle || entry.show_title || ''} (S${entry.season}E${String(entry.episode).padStart(2, '0')})`;
        } else if (entry.type === 'movie' && colors.movie && colors.movie[entry.layer]) {
            const mLayer = colors.movie[entry.layer];
            if (mLayer && mLayer.indices && mLayer.indices.length > 1) {
                const idx = mLayer.indices.indexOf(i) + 1;
                subtitle = `${mLayer.userTitle || mLayer.title} (${idx} of ${mLayer.indices.length})`;
            }
        }

        let timeStr = '';
        if (rt) {
            const h = Math.floor(rt / 60);
            const m = rt % 60;
            timeStr = (h ? `${h}h` : '') + (h && m ? ' ' : '') + (m ? `${m}m` : '');
        }

        const classes = [
            'episode-marker',
            entry.part ? 'part' : '',
            entry.premier ? 'premier' : '',
            entry.finale ? 'finale' : '',
            (entry.layer % 2) ? 'odd' : '',
        ].filter(Boolean).join(' ');

        return `
        <div class="${classes}"
             data-idx="${i}"
             style="height: calc(var(--scale) * ${Math.max(10, rt)}px);
                    margin-left: ${(entry.layer * 30) + 4}px;
                    background-color: hwb(${color} 0% 25%);
                    margin-top: calc(var(--scale) * ${Math.max(0, minHeight - rt) + 30}px / 2);
                    margin-bottom: calc(var(--scale) * ${Math.max(0, minHeight - rt) + 30}px / 2);">
            <div class="episode-detail ${(i % 2) ? 'odd' : ''}"
                 style="min-height: ${dMinH}px; max-height: calc(var(--scale) * ${dMaxH}px); width: calc(50% * var(--scale) - ${numberOfLayers} * var(--layer-size) * var(--scale) - 5px);">
                <div style="min-height: ${iMinH}px; max-height: ${iMaxH};">
                    <div class="top-bar">
                        <label><i class="fa-regular fa-bookmark"></i></label>
                        <input type="checkbox" />
                        ${subtitle ? `<span>${subtitle}</span>` : ''}
                        <span class="title">
                            ${entry.userTitle || entry.title || ''}
                            ${timeStr ? `<span class="spoiler">${timeStr}</span>` : ''}
                        </span>
                    </div>
                    <span class="spoiler episode-description">
                        ${entry.overview || 'No Description Available'}
                    </span>
                </div>
            </div>
        </div>`;
    }

    let fullHtml = '';
    schedule.forEach((entry, i) => {
        fullHtml += renderEntry(entry, i);
    });

    // Append clone of first 40 items for seamless loop
    const cloneCount = Math.min(40, schedule.length);
    for (let c = 0; c < cloneCount; c++) {
        fullHtml += renderEntry(schedule[c], c);
    }

    const instances = [];
    containers.forEach((tc) => {
        let id = tc.getAttribute('data-id');
        if (!['main', 'bookmark', 'background'].includes(id)) id = 'background';
        const vis = tc.querySelector('#scheduleVisualization');
        if (!vis) return;

        // Scroll the container rather than transforming the list: a transform or position on
        // #scheduleVisualization would become the cards' containing block and collapse their width.
        vis.innerHTML = fullHtml;

        instances.push({
            id: id,
            container: tc,
            vis: vis,
            markers: Array.from(vis.querySelectorAll('.episode-marker')),
            currentHighlighted: null,
            currentBookmarked: null,
        });
    });

    if (!instances.length || !instances[0].markers.length) return;

    // Calculate loop metrics from DOM measurements
    const firstMarker = instances[0].markers[0];
    const cloneMarker = instances[0].markers[schedule.length] || instances[0].markers[instances[0].markers.length - 1];
    const loopDistance = Math.max(1, cloneMarker.offsetTop - firstMarker.offsetTop);

    const markerTops = [];
    for (let i = 0; i < schedule.length; i++) {
        markerTops.push(instances[0].markers[i].offsetTop);
    }

    function tick() {
        const viewHeight = (window.outerHeight || window.innerHeight) * (2 / 3);
        const now = Date.now();
        const offset = ((now % loopTime) / loopTime) * loopDistance;

        const targetMid = offset + viewHeight / 2;
        let midIdx = 0;
        let low = 0, high = markerTops.length - 1;
        while (low <= high) {
            const m = (low + high) >> 1;
            if (markerTops[m] <= targetMid) {
                midIdx = m;
                low = m + 1;
            } else {
                high = m - 1;
            }
        }

        const bmIdx = Math.max(0, midIdx - 1);

        for (let j = 0; j < instances.length; j++) {
            const inst = instances[j];
            inst.container.scrollTop = offset;

            if (inst.id !== 'background') {
                if (inst.currentHighlighted !== midIdx) {
                    if (inst.currentHighlighted !== null && inst.markers[inst.currentHighlighted]) {
                        inst.markers[inst.currentHighlighted].classList.remove('highlighted');
                    }
                    if (inst.markers[midIdx]) {
                        inst.markers[midIdx].classList.add('highlighted');
                    }
                    inst.currentHighlighted = midIdx;
                }

                if (inst.id === 'bookmark') {
                    if (inst.currentBookmarked !== bmIdx) {
                        if (inst.currentBookmarked !== null && inst.markers[inst.currentBookmarked]) {
                            inst.markers[inst.currentBookmarked].classList.remove('bookmarked');
                            const prevIcon = inst.markers[inst.currentBookmarked].querySelector('label i');
                            if (prevIcon) {
                                prevIcon.className = 'fa-regular fa-bookmark';
                            }
                        }
                        if (inst.markers[bmIdx]) {
                            inst.markers[bmIdx].classList.add('bookmarked');
                            const currIcon = inst.markers[bmIdx].querySelector('label i');
                            if (currIcon) {
                                currIcon.className = 'fa-solid fa-bookmark';
                            }
                        }
                        inst.currentBookmarked = bmIdx;
                    }
                }
            }
        }

        requestAnimationFrame(tick);
    }

    requestAnimationFrame(tick);
})();
</script>
@endif
</body>
</html>
