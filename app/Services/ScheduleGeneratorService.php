<?php

namespace App\Services;

/**
 * PHP port of client/functions/generateSchedule.ts and client/components/Schedule.tsx
 *
 * Accepts the same project data shape stored in the database and returns a
 * structured schedule array mirroring the TypeScript output.
 */
class ScheduleGeneratorService
{
    /** Far more parts than anyone needs, but few enough to lay out. */
    public const MAX_REPEAT = 1000;

    public function __construct(private readonly ColorGeneratorService $colorGenerator) {}

    /**
     * Generate the full schedule from stored project data.
     *
     * @param  array<mixed>  $layers  Stored layers (after mapStoredLayers)
     * @param  array<mixed>  $mediaData  Keyed by type → id
     * @param  string  $mpSpacing  'normal' | 'closer' | 'consec'
     * @param  string|null  $bookmark  posId string or null
     * @param  array<string|null>  $titles  Layer title overrides
     * @param  float  $streak  Average streak duration in hours (0 = off)
     * @param  float  $goal  Streaks per session, or session length in hours when streaks are off (0 = off)
     * @return array<string, mixed>
     */
    public function generate(
        array $layers,
        array $mediaData,
        string $mpSpacing = 'normal',
        ?string $bookmark = null,
        array $titles = [],
        float $streak = 0,
        float $goal = 0,
        bool $showStreaks = true,
        bool $groupStreaks = false,
    ): array {
        // ── Step 1: expand each layer entry into episode/item arrays ──────────
        $expandedLayers = $this->expandLayers($layers, $mediaData);

        // ── Step 2: compute per-layer spans ───────────────────────────────────
        $layerSpans = array_map(fn ($layer) => $this->layerSpan($layer), $expandedLayers);
        $totalSpan = (float) array_sum($layerSpans);

        // ── Step 3: flatten, group multi-parters, assign mid-points ──────────
        $processed = $this->flattenAndSpace($expandedLayers, $layerSpans, $totalSpan, $mpSpacing);

        // ── Step 4: apply barriers ────────────────────────────────────────────
        $processed = $this->applyBarriers($processed, $totalSpan);

        // ── Step 5: apply streak rounding ─────────────────────────────────────
        if ($streak > 0) {
            $processed = $this->applyStreaks($processed, $layerSpans, $totalSpan, $streak);
        }

        // ── Step 6: sort by mid ───────────────────────────────────────────────
        usort($processed, function ($a, $b) {
            if ($a['mid'] == $b['mid']) {
                return ($a['layer'] ?? 0) - ($b['layer'] ?? 0);
            }

            return ($a['mid'] < $b['mid']) ? -1 : 1;
        });

        // ── Step 7: build color sets ──────────────────────────────────────────
        $sets = ['tv' => [], 'movie' => [], 'custom' => [], 'book' => []];

        foreach ($processed as $index => $entry) {
            if (array_key_exists('barrier', $entry)) {
                continue;
            }

            $this->recordSet($sets, $entry, $index, $titles);
        }

        $colors = $this->assignColors($sets);

        // ── Step 8: annotate with posIndex, posId, show, seenSpan, streakEnds ──
        $showing = $bookmark === null;
        $seenSpan = 0.0;
        $streakEnds = [];
        $streakLengths = [];
        $lastStreakKey = null;

        foreach ($processed as $i => &$entry) {
            $entry['posIndex'] = $i;

            if (array_key_exists('barrier', $entry)) {
                // Annotate barrier class (join-l / join-r / join-lr)
                $prev = $processed[$i - 1] ?? null;
                $next = $processed[$i + 1] ?? null;
                $isPrevBarrier = $prev && array_key_exists('barrier', $prev) && ($prev['layer'] ?? 0) === ($entry['layer'] ?? 0) - 1;
                $isNextBarrier = $next && array_key_exists('barrier', $next) && ($next['layer'] ?? 0) === ($entry['layer'] ?? 0) + 1;

                $entry['show'] = $showing;
                $entry['className'] = match (true) {
                    $isPrevBarrier && $isNextBarrier => 'join-lr',
                    $isPrevBarrier => 'join-l',
                    $isNextBarrier => 'join-r',
                    default => '',
                };

                continue;
            }

            $posId = $this->computePosId($entry, $colors, $i);
            $entry['posId'] = $posId;

            if (! $showing && $bookmark !== null && $posId === $bookmark) {
                $showing = true;
            }

            $entry['show'] = $showing;

            $span = $this->runtimeOf($entry);

            // Update color spans/watched
            $colorKey = $this->colorKeyForEntry($entry);

            if ($colorKey !== null) {
                [$colorType, $colorIdx] = $colorKey;

                if (! isset($colors[$colorType][$colorIdx]['span'])) {
                    $colors[$colorType][$colorIdx]['span'] = 0;
                    $colors[$colorType][$colorIdx]['watched'] = 0;
                }

                $colors[$colorType][$colorIdx]['span'] += $span;

                if (! $showing) {
                    $seenSpan += $span;
                    $colors[$colorType][$colorIdx]['watched'] += $span;
                }
            }

            // Streak tracking
            if ($streak > 0) {
                $streakKey = ($entry['mid'] ?? 0).'-'.($entry['layer_id'] ?? 0);

                if ($lastStreakKey === null) {
                    $lastStreakKey = $streakKey;
                }

                $streakIdx = count($streakEnds);
                $streakLengths[$streakIdx] = ($streakLengths[$streakIdx] ?? 0) + $span;

                if ($lastStreakKey !== $streakKey) {
                    $lastStreakKey = $streakKey;
                    $streakEnds[] = $i - 1;
                }
            }
        }
        unset($entry);

        // ── Step 9: Watch session calculation (from Schedule.tsx) ────────────
        $sessionEnds = [];
        $sessionLength = 0;

        if ($totalSpan > 0 && $goal > 0) {
            $sessionLength = $streak != 0
                ? $totalSpan / max(1, round(max(count($streakLengths) / $goal, 1)))
                : $totalSpan / max(1, round($totalSpan / ($goal * 60)));

            $targetItems = $streak != 0 ? $streakLengths : $processed;
            $runningTotal = 0;

            foreach ($targetItems as $i => $element) {
                if (is_array($element) && array_key_exists('barrier', $element)) {
                    continue;
                }

                $elementRuntime = is_numeric($element)
                    ? (float) $element
                    : $this->runtimeOf($element);

                $newTotal = $runningTotal + $elementRuntime;
                $target = $sessionLength * (count($sessionEnds) + 1);

                if (abs($target - $runningTotal) < abs($target - $newTotal)) {
                    $sessionEnds[] = $streak != 0 ? ($streakEnds[$i - 1] ?? ($i - 1)) : ($i - 1);
                    if ($streak == 0) {
                        $streakEnds[] = $i - 1;
                    }
                }

                $runningTotal = $newTotal;
            }
        }

        // ── Step 10: Group Streaks if enabled (from Schedule.tsx) ────────────
        if ($streak != 0 && $groupStreaks && $goal != 0 && count($processed) > 0) {
            $sessions = [[]];

            foreach ($processed as $i => $entry) {
                $sessions[count($sessions) - 1][] = [
                    'i' => $i,
                    'mid' => (float) ($entry['mid'] ?? 0),
                    'layer' => (int) ($entry['layer'] ?? 0),
                ];

                if (in_array($i, $sessionEnds, true)) {
                    $sessions[] = [];
                }
            }

            foreach ($sessions as $session) {
                $groups = [];
                foreach ($session as $item) {
                    $groups[$item['layer']][] = $item;
                }

                foreach ($groups as $group) {
                    $totalMid = array_sum(array_column($group, 'mid'));
                    $avgMid = $totalMid / count($group);
                    foreach ($group as $item) {
                        $processed[$item['i']]['mid'] = $avgMid;
                    }
                }
            }

            usort($processed, fn ($a, $b) => ($a['mid'] ?? 0) <=> ($b['mid'] ?? 0));

            // Re-index streakEnds to match new positions
            $newStreakEnds = [];
            foreach ($streakEnds as $endPos) {
                foreach ($processed as $idx => $entry) {
                    if (($entry['posIndex'] ?? null) === $endPos) {
                        $newStreakEnds[] = $idx;
                        break;
                    }
                }
            }
            $streakEnds = $newStreakEnds;
        }

        // Prepare Key items
        $allKeySets = array_merge(
            array_values($colors['movie']),
            array_values($colors['tv']),
            array_values($colors['custom']),
            array_values($colors['book']),
        );
        usort($allKeySets, fn ($a, $b) => ($a['indices'][0] ?? 0) - ($b['indices'][0] ?? 0));

        $seenPercentage = $totalSpan > 0 ? ($seenSpan / $totalSpan) * 100 : 0;

        return [
            'schedule' => $processed,
            'colors' => $colors,
            'keySet' => $allKeySets,
            'numberOfLayers' => count(array_filter(
                $layers,
                fn ($layer) => is_array($layer) && collect($layer)->contains(fn ($entry) => is_array($entry)),
            )),
            'seenSpan' => $seenSpan,
            'totalSpan' => $totalSpan,
            'seenPercentage' => $seenPercentage,
            'bookmark' => $bookmark,
            'titles' => $titles,
            'streak' => $streak,
            'goal' => $goal,
            'showStreaks' => $showStreaks,
            'groupStreaks' => $groupStreaks,
            'streakEnds' => $streakEnds,
            'sessionEnds' => $sessionEnds,
            'streakLengths' => $streakLengths,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 1: expand layers
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array<array<mixed>> */
    private function expandLayers(array $layers, array $mediaData): array
    {
        $expanded = [];

        foreach ($layers as $layer) {
            if (! is_array($layer)) {
                $expanded[] = [];

                continue;
            }

            $items = [];

            foreach ($layer as $entryRef) {
                if (! is_array($entryRef)) {
                    continue;
                }

                // Barrier
                if (array_key_exists('barrier', $entryRef)) {
                    $items[] = $entryRef;

                    continue;
                }

                // Media ref
                if (isset($entryRef['ref'][0], $entryRef['ref'][1])) {
                    [$type, $id] = $entryRef['ref'];
                    $entry = $mediaData[$type][$id] ?? null;

                    if ($entry === null) {
                        continue;
                    }

                    if ($type === 'movie') {
                        $items[] = array_merge($entry, ['average_run_time' => 30]);
                    } elseif ($type === 'custom') {
                        $repeat = min(max(1, (int) ($entry['repeat'] ?? 1)), self::MAX_REPEAT);
                        $subEntries = array_fill(0, $repeat, $entry);
                        $items[] = array_merge($entry, ['entries' => $subEntries]);
                    } elseif ($type === 'book') {
                        $wordsPerPage = (float) (($entry['density'] ?? 0) ?: 250);
                        $readingSpeed = 250;
                        $duration = ((float) (($entry['pageCount'] ?? 0) ?: 200) * $wordsPerPage) / $readingSpeed;
                        $items[] = array_merge($entry, ['runtime' => $duration, 'average_run_time' => $duration]);
                    } elseif ($type === 'tv') {
                        $items[] = $this->expandShow($entry, $entryRef, $mediaData[$type][$id] ?? []);
                    }
                }
            }

            $expanded[] = $items;
        }

        return $expanded;
    }

    /** @param array<mixed> $entry @param array<mixed> $entryRef @param array<mixed> $rawEntry */
    private function expandShow(array $entry, array $entryRef, array $rawEntry): array
    {
        $inRange = ! isset($entryRef['start']);
        $episodes = [];

        foreach ($entry['seasons'] ?? [] as $season) {
            foreach ($season['episodes'] ?? [] as $num => $episode) {
                $pos = $season['season'].':'.$episode['episode'];

                if (! $inRange) {
                    if (($entryRef['start'] ?? null) === $pos) {
                        $inRange = true;
                    } else {
                        continue;
                    }
                }

                $episodeRunTime = $rawEntry['episode_run_time'] ?? null;

                $episodes[] = array_merge($episode, [
                    'average_run_time' => is_numeric($episodeRunTime) && $episodeRunTime > 0 ? (float) $episodeRunTime : 30,
                    'season' => $season['season'],
                    'show_id' => $entry['id'],
                    'show_title' => $entry['userTitle'] ?? $entry['title'],
                    'premier' => $num === 0,
                    'finale' => $num === count($season['episodes']) - 1,
                ]);

                if (isset($entryRef['end']) && $entryRef['end'] === $pos) {
                    $inRange = false;
                }
            }
        }

        return array_merge($entry, ['seasons' => null, 'episodes' => $episodes]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 2: layer spans
    // ─────────────────────────────────────────────────────────────────────────

    private function layerSpan(array $layer): float
    {
        $span = 0.0;

        foreach ($layer as $entry) {
            if (array_key_exists('barrier', $entry)) {
                continue;
            }

            if (isset($entry['episodes']) && is_array($entry['episodes']) && ($entry['type'] ?? '') === 'tv') {
                foreach ($entry['episodes'] as $ep) {
                    $span += $this->runtimeOf($ep);
                }
            } elseif (isset($entry['entries'])) {
                // custom
                $span += $this->runtimeOf($entry) * count($entry['entries']);
            } else {
                $span += $this->runtimeOf($entry);
            }
        }

        return $span;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 3: flatten, group multi-parters, assign mid-points
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array<array<mixed>> */
    private function flattenAndSpace(array $expandedLayers, array $layerSpans, float $totalSpan, string $mpSpacing): array
    {
        $result = [];

        foreach ($expandedLayers as $layerIdx => $layer) {
            $layerSpan = $layerSpans[$layerIdx] ?? 0;

            if ($layerSpan == 0) {
                continue;
            }

            $padding = ($totalSpan - $layerSpan) / $layerSpan;

            // Flatten episodes out of tv/custom/book entries, keeping layer_id
            $flat = [];

            foreach ($layer as $layerId => $entry) {
                if (array_key_exists('barrier', $entry)) {
                    $flat[] = array_merge($entry, ['layer_id' => $layerId, 'layer' => $layerIdx]);

                    continue;
                }

                $type = $entry['type'] ?? '';

                if ($type === 'tv') {
                    foreach ($entry['episodes'] ?? [] as $ep) {
                        $flat[] = array_merge($ep, ['layer_id' => $layerId, 'layer' => $layerIdx, 'set' => $entry['id'] ?? null]);
                    }
                } elseif ($type === 'custom') {
                    foreach ($entry['entries'] ?? [] as $ep) {
                        $flat[] = array_merge($ep, ['layer_id' => $layerId, 'layer' => $layerIdx, 'set' => $entry['id'] ?? null]);
                    }
                } elseif ($type === 'book') {
                    $flat[] = array_merge($entry, ['layer_id' => $layerId, 'layer' => $layerIdx]);
                } else {
                    // movie
                    $flat[] = array_merge($entry, ['layer_id' => $layerId, 'layer' => $layerIdx]);
                }
            }

            // Group multi-parters (entries whose title matches "Title (N)")
            $condensed = $this->groupMultiParters($flat, $mpSpacing);

            // Assign mid-points
            $start = 0.0;
            $spaced = [];

            foreach ($condensed as $entry) {
                if (array_key_exists('barrier', $entry)) {
                    $spaced[] = array_merge($entry, ['mid' => $start]);

                    continue;
                }

                if (($entry['_multi'] ?? false) && $mpSpacing === 'closer') {
                    // Closer spacing: compress the multi-parter into a narrower band
                    $groupRuntime = $this->runtimeOf($entry);
                    $area = ($groupRuntime * $padding + $groupRuntime) / 4;
                    $start += $area;

                    foreach ($entry['episodes'] as $part) {
                        $partRuntime = $this->runtimeOf($part);
                        $mid = $start + ($partRuntime * $padding / 2 + $partRuntime / 2 / 2);
                        $start += ($partRuntime * $padding + $partRuntime) / 2;
                        $spaced[] = array_merge($part, ['mid' => $mid]);
                    }

                    $start += $area;
                } elseif (($entry['_multi'] ?? false) && $mpSpacing === 'consec') {
                    // Consecutive: all parts share the same mid
                    $groupRuntime = $this->runtimeOf($entry);
                    $mid = $start + ($groupRuntime * $padding) / 2 + $groupRuntime / 2;
                    $start += $groupRuntime * $padding + $groupRuntime;

                    foreach ($entry['episodes'] as $part) {
                        $spaced[] = array_merge($part, ['mid' => $mid]);
                    }
                } else {
                    $runtime = $this->runtimeOf($entry);
                    $mid = $start + ($runtime * $padding) / 2 + $runtime / 2;
                    $start += $runtime * $padding + $runtime;
                    $spaced[] = array_merge($entry, ['mid' => $mid]);
                }
            }

            $result = array_merge($result, $spaced);
        }

        return $result;
    }

    /**
     * Group consecutive episodes whose titles match /^(.*) \((\d+)\)$/
     * into multi-parter groups, mirroring the TypeScript forEach logic.
     *
     * @param  array<array<mixed>>  $flat
     * @return array<array<mixed>>
     */
    private function groupMultiParters(array $flat, string $mpSpacing): array
    {
        $condensed = [];
        $series = [];
        $temp = null;

        $flush = function () use (&$condensed, &$series, $mpSpacing) {
            if (empty($series)) {
                return;
            }

            $first = $series[0];
            $titles = array_column($series, 'title');
            $allSame = count(array_unique($titles)) === 1;
            $seriesLen = count($series);

            if ($allSame) {
                $series = array_map(fn ($ce) => array_merge($ce, [
                    'title' => "{$ce['title']} (Part {$ce['part']} of {$seriesLen})",
                    'part' => $ce['part'],
                ]), $series);
            } else {
                $series = array_map(fn ($ce) => array_merge($ce, [
                    'title' => "{$ce['title']} (Arc {$ce['part']} of {$seriesLen})",
                    'part' => $ce['part'],
                ]), $series);
            }

            if ($mpSpacing === 'normal') {
                foreach ($series as $ep) {
                    $condensed[] = $ep;
                }
            } else {
                $runtime = array_sum(array_map(fn ($ep) => $this->runtimeOf($ep), $series));
                $condensed[] = [
                    '_multi' => true,
                    'type' => 'multiple',
                    'runtime' => $runtime,
                    'average_run_time' => $series[0]['average_run_time'] ?? 0,
                    'episodes' => $series,
                    'layer' => $first['layer'] ?? 0,
                    'layer_id' => $first['layer_id'] ?? 0,
                ];
            }

            $series = [];
        };

        foreach ($flat as $entry) {
            if (array_key_exists('barrier', $entry) || ($entry['type'] ?? '') === 'custom') {
                $flush();
                $condensed[] = $entry;

                continue;
            }

            $title = $entry['title'] ?? '';
            $matches = [];

            if ($title && preg_match('/^(.*) \((\d+)\)$/', $title, $matches)) {
                $cleanTitle = $matches[1];
                $part = (int) $matches[2];

                if (count($series) + 1 === $part) {
                    $series[] = array_merge($entry, ['title' => $cleanTitle, 'part' => $part]);

                    continue;
                } else {
                    $temp = array_merge($entry, ['title' => $cleanTitle, 'part' => $part]);
                }
            }

            $flush();

            if ($temp !== null) {
                $series = [$temp];
                $temp = null;

                continue;
            }

            $condensed[] = $entry;
        }

        $flush();

        return $condensed;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 4: apply barriers (stretch/compress sections to barrier percentages)
    // ─────────────────────────────────────────────────────────────────────────

    /** @param array<array<mixed>> $processed */
    private function applyBarriers(array $processed, float $totalSpan): array
    {
        // Group by layer
        $byLayer = [];

        foreach ($processed as $entry) {
            $layer = $entry['layer'] ?? 0;
            $byLayer[$layer][] = $entry;
        }

        $result = [];

        foreach ($byLayer as $layer) {
            $hasBarrier = false;

            foreach ($layer as $e) {
                if (array_key_exists('barrier', $e)) {
                    $hasBarrier = true;
                    break;
                }
            }

            if (! $hasBarrier) {
                $result = array_merge($result, $layer);

                continue;
            }

            $nextBarrier = null;

            foreach ($layer as $e) {
                if (array_key_exists('barrier', $e)) {
                    $nextBarrier = $e;
                    break;
                }
            }

            $oStart = 0.0;
            $oEnd = $nextBarrier['mid'] ?? 0.0;
            $tStart = 0.0;
            $tEnd = $this->barrierTarget($totalSpan, $nextBarrier['barrier'] ?? null);

            foreach ($layer as $i => $entry) {
                $mid = $entry['mid'] ?? 0.0;
                $oRange = $oEnd - $oStart;
                $newMid = $oRange > 0
                    ? (($mid - $oStart) / $oRange) * ($tEnd - $tStart) + $tStart
                    : $tStart;

                if (array_key_exists('barrier', $entry)) {
                    $nextBarrierEntry = null;

                    foreach (array_slice($layer, $i + 1) as $e) {
                        if (array_key_exists('barrier', $e)) {
                            $nextBarrierEntry = $e;
                            break;
                        }
                    }

                    $oStart = $mid ?: $oStart;
                    $oEnd = $nextBarrierEntry !== null ? ($nextBarrierEntry['mid'] ?: $oEnd) : $totalSpan;
                    $tStart = $this->barrierTarget($totalSpan, $entry['barrier']);
                    $tEnd = $this->barrierTarget($totalSpan, $nextBarrierEntry['barrier'] ?? null);
                }

                $result[] = array_merge($entry, ['mid' => $newMid]);
            }
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 5: apply streak rounding
    // ─────────────────────────────────────────────────────────────────────────

    /** @param array<array<mixed>> $processed */
    private function applyStreaks(array $processed, array $layerSpans, float $totalSpan, float $streak): array
    {
        // Group by layer, apply streak rounding, re-merge
        $byLayer = [];

        foreach ($processed as $entry) {
            $layer = $entry['layer'] ?? 0;
            $byLayer[$layer][] = $entry;
        }

        $result = [];

        foreach ($byLayer as $layerIdx => $layer) {
            $layerSpan = $layerSpans[$layerIdx] ?? 1;

            if ($layerSpan <= 0) {
                $result = array_merge($result, $layer);

                continue;
            }

            $streakLength = round($streak * $layerSpan * 60) / $layerSpan;

            if ($streakLength <= 0) {
                $result = array_merge($result, $layer);

                continue;
            }

            foreach ($layer as $entry) {
                $mid = (float) ($entry['mid'] ?? 0);
                $mid /= $totalSpan / $layerSpan;
                $mid = ceil($mid / $streakLength) * $streakLength;
                $mid /= $layerSpan / $totalSpan;
                $result[] = array_merge($entry, ['mid' => $mid]);
            }
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 7: color sets
    // ─────────────────────────────────────────────────────────────────────────

    /** @param array<string, array<mixed>> $sets */
    private function recordSet(array &$sets, array $entry, int $index, array $titles): void
    {
        $type = $entry['type'] ?? null;
        $layer = $entry['layer'] ?? 0;

        if (isset($entry['show_id'])) {
            $showId = $entry['show_id'];

            if (! isset($sets['tv'][$showId])) {
                $sets['tv'][$showId] = [
                    'id' => $showId,
                    'title' => $entry['show_title'] ?? '',
                    'userTitle' => null,
                    'indices' => [$index],
                    'type' => 'tv',
                ];
            } else {
                $sets['tv'][$showId]['indices'][] = $index;
            }

            return;
        }

        if ($type === 'custom') {
            $customId = $entry['set'] ?? $entry['id'] ?? 0;

            if (! isset($sets['custom'][$customId])) {
                $sets['custom'][$customId] = [
                    'title' => $entry['title'] ?? '',
                    'userTitle' => null,
                    'indices' => [$index],
                    'type' => 'custom',
                    'layer' => $customId,
                ];
            } else {
                $sets['custom'][$customId]['indices'][] = $index;
            }

            return;
        }

        if ($type === 'movie' || $type === 'book') {
            if (! isset($sets[$type][$layer])) {
                $sets[$type][$layer] = [
                    'title' => "'".($entry['userTitle'] ?? $entry['title'] ?? '')."'",
                    'userTitle' => $titles[$layer] ?? null,
                    'indices' => [$index],
                    'layer' => $layer,
                    'type' => $type,
                ];
            } elseif (str_ends_with((string) ($sets[$type][$layer]['title'] ?? ''), "'")) {
                $sets[$type][$layer]['title'] .= ' & other '.$type.'s';
                $sets[$type][$layer]['indices'][] = $index;
            } else {
                $sets[$type][$layer]['indices'][] = $index;
            }
        }
    }

    /** @param array<string, array<mixed>> $sets @return array<string, array<mixed>> */
    private function assignColors(array $sets): array
    {
        $allSets = array_merge(
            array_values($sets['movie']),
            array_values($sets['tv']),
            array_values($sets['custom']),
            array_values($sets['book']),
        );

        // Sort by first index (chronological appearance)
        usort($allSets, fn ($a, $b) => ($a['indices'][0] ?? 0) - ($b['indices'][0] ?? 0));

        $n = count($allSets);
        $hues = $this->colorGenerator->generate($n) ?? [];

        $colors = ['tv' => [], 'movie' => [], 'custom' => [], 'book' => []];

        foreach ($allSets as $i => $set) {
            $hue = $hues[$i] ?? 0;
            $type = $set['type'] ?? 'movie';
            $key = $type === 'tv' ? ($set['id'] ?? 0) : ($set['layer'] ?? 0);

            $colors[$type][$key] = array_merge($set, ['color' => $hue]);
        }

        return $colors;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Read an entry's duration the way the original client did (`runtime || average_run_time || 0`),
     * so zero or empty runtimes fall back to the average instead of collapsing the entry.
     */
    private function runtimeOf(array $entry): float
    {
        foreach (['runtime', 'average_run_time'] as $key) {
            $value = $entry[$key] ?? null;

            if (is_numeric($value) && (float) $value != 0) {
                return (float) $value;
            }
        }

        return 0.0;
    }

    /**
     * Convert a barrier percentage into a schedule position. Like the original client,
     * an unset or zero percentage is treated as the end of the schedule.
     */
    private function barrierTarget(float $totalSpan, mixed $percentage): float
    {
        $percentage = is_numeric($percentage) ? (float) $percentage : 0.0;

        return $totalSpan * (($percentage ?: 100) / 100);
    }

    public function computePosId(array $entry, array $colors, int $i): string
    {
        $layer = $entry['layer'] ?? 0;
        $layerId = $entry['layer_id'] ?? 0;
        $type = $entry['type'] ?? '';

        if (isset($entry['show_id'])) {
            return "{$layer}-{$layerId}-".($entry['id'] ?? $i);
        }

        if ($type === 'movie') {
            return "{$layer}-{$layerId}";
        }

        if ($type === 'book') {
            return "{$layer}-{$layerId}-".($entry['id'] ?? $i);
        }

        if ($type === 'custom') {
            $customSet = $entry['set'] ?? $entry['id'] ?? 0;
            $indices = $colors['custom'][$customSet]['indices'] ?? [];
            $pos = array_search($i, $indices, true);

            return "{$layer}-{$layerId}-".($pos !== false ? $pos : $i);
        }

        return "{$layer}-{$layerId}-{$i}";
    }

    /** @return array{0: string, 1: int|string}|null */
    private function colorKeyForEntry(array $entry): ?array
    {
        $layer = $entry['layer'] ?? 0;
        $type = $entry['type'] ?? '';

        if (isset($entry['show_id'])) {
            return ['tv', (int) $entry['show_id']];
        }

        if ($type === 'movie') {
            return ['movie', (int) $layer];
        }

        if ($type === 'book') {
            return ['book', (int) $layer];
        }

        if ($type === 'custom') {
            $set = $entry['set'] ?? $entry['id'] ?? 0;

            return ['custom', $set];
        }

        return null;
    }
}
