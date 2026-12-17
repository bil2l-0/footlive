
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use App\Services\TvsiirMatchImporter;
use App\Models\MatchGame;

$authenticateBot = function (Request $request): bool {
    $token = config('services.footlive.bot_token');

    return !empty($token)
        && hash_equals($token, (string) $request->bearerToken());
};

// Test connection
Route::post('/bot/heartbeat', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    return response()->json([
        'status' => 'ok',
        'message' => 'FootLive bot connected',
        'time' => now()->toIso8601String(),
    ]);
});

// Import matches
Route::post('/bot/import-matches', function (
    Request $request,
    TvsiirMatchImporter $importer
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    try {
        $result = $importer->import();

        return response()->json([
            'status' => 'success',
            'result' => $result,
        ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Import failed',
        ], 500);
    }
});


// Pending fixtures awaiting 365Scores competition enrichment.
Route::get('/bot/pending-competition-candidates', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = \\App\\Models\\PendingMatch::query()
        ->where('review_status', 'pending')
        ->whereBetween('starts_at', [now()->subHours(8), now()->addDays(2)])
        ->where(function ($query) {
            $query->whereNull('competition_name')
                ->orWhereNull('country_flag')
                ->orWhereNull('competition_type');
        })
        ->orderBy('starts_at')
        ->limit(150)
        ->get();

    return response()->json([
        'status' => 'success',
        'matches' => $matches->map(fn ($match) => [
            'external_id' => $match->external_id,
            'home_team_name' => $match->home_team_name,
            'away_team_name' => $match->away_team_name,
            'starts_at' => $match->starts_at?->toIso8601String(),
            'source_url' => $match->source_url,
        ])->values(),
    ]);
});

Route::post('/bot/save-pending-competition', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'external_id' => ['required', 'string', 'max:100', 'exists:pending_matches,external_id'],
        'competition_name' => ['required', 'string', 'max:190'],
        'competition_logo' => ['nullable', 'url', 'max:2000'],
        'country' => ['nullable', 'string', 'max:100'],
        'country_flag' => ['nullable', 'url', 'max:2000'],
        'competition_type' => ['required', 'in:domestic,international'],
        'source_url' => ['nullable', 'url', 'max:1000'],
        'source_match_id' => ['nullable', 'string', 'max:100'],
    ]);

    $pending = \\App\\Models\\PendingMatch::where('external_id', $data['external_id'])
        ->where('review_status', 'pending')
        ->firstOrFail();

    $raw = is_array($pending->raw_data) ? $pending->raw_data : [];
    $raw['365scores_competition'] = [
        'source_match_id' => $data['source_match_id'] ?? null,
        'source_url' => $data['source_url'] ?? null,
        'matched_at' => now()->toIso8601String(),
    ];

    $pending->update([
        'competition_name' => $data['competition_name'],
        'competition_source_name' => $data['competition_name'],
        'competition_logo' => $data['competition_type'] === 'international' ? ($data['competition_logo'] ?? null) : null,
        'country' => $data['country'] ?? null,
        'country_flag' => $data['country_flag'] ?? null,
        'competition_type' => $data['competition_type'],
        'raw_data' => $raw,
    ]);

    return response()->json(['status' => 'success', 'external_id' => $pending->external_id]);
});

// Get eligible matches for SirTV bot
Route::get('/bot/stream-candidates', function (
    Request $request
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = MatchGame::query()
        ->with(['homeTeam', 'awayTeam'])
        ->whereNull('stream_url')
        ->whereNotNull('starts_at')
        ->whereBetween('starts_at', [
            now()->subHours(6),
            now()->addMinutes(30),
        ])
        ->where(function ($query) {
            $query->whereNull('status')
                ->orWhere('status', '!=', 'finished');
        })
        ->orderBy('starts_at')
        ->get();

    return response()->json([
        'status' => 'success',
        'count' => $matches->count(),
        'matches' => $matches->map(function ($match) {
            return [
                'match_game_id' => $match->id,
                'home_team_name' => $match->homeTeam?->name,
                'away_team_name' => $match->awayTeam?->name,
                'home_team_logo' => $match->homeTeam?->logo,
                'away_team_logo' => $match->awayTeam?->logo,
                'starts_at' => $match->starts_at,
            ];
        })->values(),
    ]);
});

// Mark a match as not found on SirTV
Route::post('/bot/mark-stream-not-found', function (
    Request $request
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer'],
    ]);

    $match = MatchGame::findOrFail($data['match_game_id']);

    if ($match->stream_url) {
        return response()->json([
            'status' => 'already_saved',
            'message' => 'This match already has a stream.',
        ]);
    }

    if (!$match->stream_not_found_at) {
        $match->stream_not_found_at = now();
        $match->save();
    }

    return response()->json([
        'status' => 'success',
        'message' => 'Match marked as not found. It can be checked again.',
        'match_game_id' => $match->id,
    ]);
});

// Save discovered stream URL
Route::post('/bot/save-stream', function (
    Request $request
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer'],
        'stream_url' => ['required', 'url', 'max:2000'],
    ]);

    $url = $data['stream_url'];
    $parsed = parse_url($url);
    $host = strtolower($parsed['host'] ?? '');
    $path = $parsed['path'] ?? '';

    if (
        !preg_match('/(^|\.)((sirtv\.info)|(siiir\.online))$/i', $host) ||
        $path !== '/playerv5.php'
    ) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL is not from the approved provider.',
        ], 422);
    }

    parse_str($parsed['query'] ?? '', $params);

    if (empty($params['match']) || empty($params['key'])) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL is incomplete.',
        ], 422);
    }

    $match = MatchGame::findOrFail($data['match_game_id']);

    // A finished match must never receive a new player URL.
    if ($match->status === 'finished') {
        return response()->json([
            'status' => 'finished',
            'message' => 'Match has already finished; stream was not saved.',
            'match_game_id' => $match->id,
        ], 409);
    }

    // Save URL only if no URL exists.
    // Keep the previously saved URL unchanged.
    if (empty($match->stream_url)) {
        $match->stream_url = $url;
    }

    // SirTV owns the transition to LIVE: only a real saved player URL
    // plus a reached kickoff time may mark a match as live.
    // Never auto-finish here; 365Scores confirms FT and applies a 15-minute delay.
    if (
        $match->status !== 'finished' &&
        !empty($match->stream_url) &&
        $match->starts_at &&
        $match->starts_at->lte(now())
    ) {
        // Initialize the score only at the moment SirTV first confirms LIVE.
        // Later 365Scores updates must not be overwritten by repeated SirTV checks.
        if ($match->status !== 'live') {
            $match->status = 'live';
            $match->home_score = 0;
            $match->away_score = 0;
        } else {
            $match->home_score ??= 0;
            $match->away_score ??= 0;
        }
    }

    $match->save();

    return response()->json([
        'status' => 'success',
        'message' => 'Stream checked and match status updated.',
        'match_game_id' => $match->id,
        'match_status' => $match->status,
        'stream_saved' => !empty($match->stream_url),
    ]);
});

// Automatically update match statuses
Route::post('/bot/update-match-statuses', function (
    Request $request
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $now = now();

    $matches = MatchGame::query()
        ->where('status', '!=', 'finished')
        ->whereNull('api_fixture_id')
        ->whereNotNull('starts_at')
        ->whereNotNull('stream_url')
        ->where('starts_at', '<=', $now)
        ->get();

    $updated = 0;
    $live = 0;

    foreach ($matches as $match) {
        // SirTV can mark a match LIVE only when its player URL exists
        // and kickoff has arrived. This scheduler never marks matches finished.
        if ($match->status !== 'live') {
            // Set a clean 0-0 score once, when SirTV first moves the match to LIVE.
            $match->status = 'live';
            $match->home_score = 0;
            $match->away_score = 0;
            $match->save();
            $updated++;
        } elseif ($match->home_score === null || $match->away_score === null) {
            // Fill missing scores without overwriting a score already supplied by 365Scores.
            $match->home_score ??= 0;
            $match->away_score ??= 0;
            $match->save();
        }
        $live++;
    }

    return response()->json([
        'status' => 'success',
        'updated' => $updated,
        'live_matches_with_stream' => $live,
        'auto_finished' => 0,
        'checked_at' => $now->toIso8601String(),
    ]);
});

// AiScore Puppeteer trial: matches eligible for source matching.
Route::get('/bot/aiscore-candidates', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = MatchGame::query()
        ->with(['homeTeam', 'awayTeam'])
        ->whereNotNull('starts_at')
        // Include matches whose stored kickoff may be shifted by timezone
        // conversion or imported late. 365Scores itself is the authority for
        // the current match status, so recently finished rows must be rechecked.
        ->whereBetween('starts_at', [
            now()->subHours(8),
            now()->addHours(30),
        ])
        // Recheck recently finished matches too: a prior scrape or
        // fallback may have marked a still-live match as finished.
        ->whereIn('status', ['scheduled', 'live', 'finished'])
        ->orderBy('starts_at')
        ->get();

    return response()->json([
        'status' => 'success',
        'count' => $matches->count(),
        'matches' => $matches->map(function ($match) {
            return [
                'match_game_id' => $match->id,
                'home_team_name' => $match->homeTeam?->name,
                'away_team_name' => $match->awayTeam?->name,
                'starts_at' => $match->starts_at?->toIso8601String(),
                'aiscore_match_id' => $match->aiscore_match_id,
            ];
        })->values(),
    ]);
});

// Save only approved AiScore match fields. Team names/logos and stream_url
// are deliberately excluded and are never changed by this endpoint.
Route::post('/bot/save-aiscore-data', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer', 'exists:match_games,id'],
        'aiscore_match_id' => ['required', 'string', 'max:100'],
        'data' => ['required', 'array'],
        'data.score' => ['nullable', 'array'],
        'data.score.home' => ['nullable', 'integer', 'min:0', 'max:99'],
        'data.score.away' => ['nullable', 'integer', 'min:0', 'max:99'],
        'data.status' => ['nullable', 'in:scheduled,live,finished,postponed,cancelled,suspended'],
        'data.minute' => ['nullable', 'integer', 'min:0', 'max:150'],
        'data.stadium' => ['nullable', 'string', 'max:190'],
        'data.referee' => ['nullable', 'string', 'max:190'],
        'data.statistics' => ['nullable', 'array'],
        'data.lineups' => ['nullable', 'array'],
        'data.events' => ['nullable', 'array'],
        'data.raw_text' => ['nullable', 'string', 'max:30000'],
        'data.source_url' => ['nullable', 'url', 'max:1000'],
        'data.updated_at' => ['nullable', 'date'],
    ]);

    $match = MatchGame::findOrFail($data['match_game_id']);

    $duplicate = MatchGame::where('aiscore_match_id', $data['aiscore_match_id'])
        ->where('id', '!=', $match->id)
        ->exists();

    if ($duplicate) {
        return response()->json([
            'status' => 'duplicate_source_match',
            'match_game_id' => $match->id,
        ], 409);
    }

    $source = $data['data'];
    $previousSourceMatchId = trim((string) ($match->aiscore_match_id ?? ''));
    $incomingSourceMatchId = trim((string) $data['aiscore_match_id']);
    $sourceFixtureChanged = $previousSourceMatchId !== $incomingSourceMatchId;
    $match->aiscore_match_id = $incomingSourceMatchId;

    // Data from a different source fixture must never leak into this match.
    // For the same verified fixture, preserve good arrays during temporary tab failures.
    $existingSource = $sourceFixtureChanged
        ? []
        : (is_array($match->aiscore_data) ? $match->aiscore_data : []);
    foreach ($source as $key => $value) {
        if (in_array($key, ['statistics', 'lineups', 'events'], true) && empty($value)) {
            continue;
        }
        if ($value === null || $value === '') {
            continue;
        }

        // Lineups are published team-by-team. Merge by team name so a scrape
        // that sees only one selector never erases the other confirmed XI.
        if ($key === 'lineups' && !empty($value)) {
            $mergedLineups = collect($existingSource['lineups'] ?? [])
                ->keyBy(fn ($lineup) => mb_strtolower(trim((string) ($lineup['team'] ?? ''))));
            foreach ($value as $lineup) {
                $teamName = mb_strtolower(trim((string) ($lineup['team'] ?? '')));
                if ($teamName !== '') {
                    $mergedLineups->put($teamName, $lineup);
                }
            }
            $existingSource['lineups'] = $mergedLineups->values()->all();
            continue;
        }

        $existingSource[$key] = $value;
    }
    $match->aiscore_data = $existingSource;

    if (!empty($source['stadium'])) $match->stadium = $source['stadium'];
    if (!empty($source['referee'])) $match->referee = $source['referee'];
    // SirTV is the authority that a match has actually entered LIVE:
    // it must have found a valid stream and kickoff must have arrived.
    // Do not accept a 365Scores score/minute while FootLive still considers
    // the match scheduled; this blocks false values such as 20-0.
    $sourceStatus = $source['status'] ?? null;
    $sirTvConfirmedLive = in_array($match->status, ['live', 'finished'], true);
    if (array_key_exists('minute', $source)) {
        $match->live_minute = $sirTvConfirmedLive
            && in_array($sourceStatus, ['live', 'finished'], true)
            ? $source['minute']
            : null;
    }
    if (
        $sirTvConfirmedLive
        && in_array($sourceStatus, ['live', 'finished'], true)
        && isset($source['score']['home'], $source['score']['away'])
    ) {
        $match->home_score = $source['score']['home'];
        $match->away_score = $source['score']['away'];
    } elseif ($sourceStatus === 'scheduled' && !$sirTvConfirmedLive) {
        // A confirmed not-started fixture must not retain a false score.
        $match->home_score = null;
        $match->away_score = null;
    }

    // 365Scores must NEVER change scheduled/live status. SirTV owns those
    // states: it changes a match to LIVE only after finding a valid player URL
    // and reaching kickoff. 365Scores may mark FINISHED only after its FT
    // status has remained confirmed for at least 15 minutes.
    if ($sourceStatus === 'finished') {
        $detectedAt = $existingSource['finished_detected_at'] ?? null;
        if (empty($detectedAt)) {
            $detectedAt = now()->toIso8601String();
            $existingSource['finished_detected_at'] = $detectedAt;
            $match->aiscore_data = $existingSource;
        }

        try {
            $finishConfirmedAt = \Illuminate\Support\Carbon::parse($detectedAt)->addMinutes(15);
            if ($finishConfirmedAt->lte(now())) {
                $match->status = 'finished';
                $match->stream_url = null;
            }
        } catch (\Throwable $e) {
            // Invalid detection timestamp: restart the 15-minute confirmation window.
            $existingSource['finished_detected_at'] = now()->toIso8601String();
            $match->aiscore_data = $existingSource;
        }
    } elseif (in_array($sourceStatus, ['scheduled', 'live'], true)) {
        unset($existingSource['finished_detected_at']);
        $match->aiscore_data = $existingSource;
    }

    $match->save();

    return response()->json([
        'status' => 'success',
        'match_game_id' => $match->id,
        'updated_at' => $match->updated_at?->toIso8601String(),
        'has_score' => isset($source['score']['home'], $source['score']['away']),
        'lineups_count' => count($source['lineups'] ?? []),
        'events_count' => count($source['events'] ?? []),
    ]);
});

// Run Laravel Scheduler from GitHub Actions
Route::post('/bot/run-scheduler', function (
    Request $request
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json([
            'status' => 'error',
            'message' => 'Unauthorized',
        ], 401);
    }

    try {
        $exitCode = Artisan::call('schedule:run');
        $output = Artisan::output();

        if ($exitCode !== 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Scheduler failed',
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Scheduler executed',
            'output' => $output,
            'time' => now()->toIso8601String(),
        ]);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Scheduler execution failed',
        ], 500);
    }
});
