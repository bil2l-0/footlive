
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use App\Services\TvsiirMatchImporter;
use App\Services\TvsiirRemovedMatchMonitor;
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

// Monitor TVSiir and remove only upcoming source-owned fixtures that disappeared.
Route::post('/bot/monitor-tvsiir-removals', function (
    Request $request,
    TvsiirRemovedMatchMonitor $monitor
) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    try {
        $result = $monitor->monitor();
        $httpStatus = ($result['status'] ?? '') === 'success' ? 200 : 503;
        return response()->json($result, $httpStatus);
    } catch (\Throwable $e) {
        report($e);
        return response()->json([
            'status' => 'error',
            'deleted' => 0,
            'message' => 'TVSiir removal monitor failed.',
        ], 500);
    }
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
        $hasErrors = !empty($result['errors']);

        return response()->json([
            'status' => $hasErrors ? 'partial_failure' : 'success',
            'result' => $result,
        ], $hasErrors ? 503 : 200);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Import failed',
        ], 500);
    }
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
        ->where(function ($query) {
            // Check matches without a stream, plus legacy Enzonic links that
            // must be replaced by the original SirTV URL.
            $query->whereNull('stream_url')
                ->orWhere('stream_url', 'like', '%enzonic.com%')
                ->orWhere('stream_url', 'like', '%enzonic.dev%');
        })
        ->whereNotNull('starts_at')
        ->whereBetween('starts_at', [
            now()->subHours(4),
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
                'stream_url' => $match->stream_url,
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

    $sirTvHostPattern = '/(^|\\.)((sirtv\\.info)|(siiir\\.online)|(sirtv\\.top)|(tvsiir\\.co)|(tvsiiir\\.co))$/i';
    $approvedSirTvHost = preg_match($sirTvHostPattern, $host);
    $sirTvPlayerPath = $path === '/playerv5.php';
    $sirTvHardPath = preg_match('/^\\/hard\\/[a-z0-9_-]+\\.html$/i', $path);

    // Enzonic URLs are accepted only when they wrap a valid, approved SirTV player URL.
    $approvedEnzonicHost = $host === 'enzonic.com'
        || str_ends_with($host, '.enzonic.com')
        || $host === 'enzonic.dev'
        || str_ends_with($host, '.enzonic.dev');
    $enzonicHttps = ($parsed['scheme'] ?? '') === 'https';
    $enzonicPath = $path === '/' || $path === '';
    $enzonicParams = [];
    parse_str($parsed['query'] ?? '', $enzonicParams);
    $wrappedSirTvUrl = $enzonicParams['url'] ?? $enzonicParams['u'] ?? null;
    $wrappedParsed = is_string($wrappedSirTvUrl) ? parse_url($wrappedSirTvUrl) : false;
    $wrappedHost = strtolower($wrappedParsed['host'] ?? '');
    $wrappedPath = $wrappedParsed['path'] ?? '';
    $wrappedParams = [];
    parse_str($wrappedParsed['query'] ?? '', $wrappedParams);
    $wrappedPlayerPath = $wrappedPath === '/playerv5.php'
        || preg_match('/^\/hard\/[a-z0-9_-]+\.html$/i', $wrappedPath);
    $wrappedMatchId = $wrappedParams['match'] ?? $wrappedParams['m'] ?? null;
    $wrappedIsValidSirTv = $wrappedParsed
        && preg_match($sirTvHostPattern, $wrappedHost)
        && $wrappedPlayerPath
        && $wrappedMatchId !== null
        && ctype_digit((string) $wrappedMatchId)
        && ($wrappedPath !== '/playerv5.php' || !empty($wrappedParams['key']));

    $directSirTvUrl = $approvedSirTvHost && ($sirTvPlayerPath || $sirTvHardPath);
    $cleanEnzonicUrl = $approvedEnzonicHost && $enzonicHttps && $enzonicPath && $wrappedIsValidSirTv;

    if (!$directSirTvUrl) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL must be an approved direct SirTV player URL.',
        ], 422);
    }

    if ($directSirTvUrl) {
        $params = [];
        parse_str($parsed['query'] ?? '', $params);

        if (
            (empty($params['match']) && empty($params['m'])) ||
            !ctype_digit((string) ($params['match'] ?? $params['m'] ?? '')) ||
            ($sirTvPlayerPath && empty($params['key']))
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Stream URL is incomplete or has no valid KoraFor match ID.',
            ], 422);
        }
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
    $existingParsed = $match->stream_url ? parse_url($match->stream_url) : false;
    $existingHost = strtolower($existingParsed['host'] ?? '');
    $existingIsEnzonic = $existingHost === 'enzonic.com'
        || str_ends_with($existingHost, '.enzonic.com')
        || $existingHost === 'enzonic.dev'
        || str_ends_with($existingHost, '.enzonic.dev');

    // Save a new direct SirTV URL when empty, or replace a legacy Enzonic URL.
    // Enzonic is no longer part of the stream workflow.
    if (empty($match->stream_url) || ($directSirTvUrl && $existingIsEnzonic)) {
        $match->stream_url = $url;
    }

    // SirTV owns the transition to LIVE: only a real saved player URL
    // plus a reached kickoff time may mark a match as live.
    // KoraFor is authoritative for match score and final status.
    if (
        $match->status !== 'finished' &&
        !empty($match->stream_url) &&
        $match->starts_at &&
        $match->starts_at->lte(now())
    ) {
        // Initialize the score only at the moment SirTV first confirms LIVE.
        // Later API-Football score updates must not be overwritten by repeated SirTV checks.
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

    // Never finish a match just because its kickoff belongs to a previous date.
    // Some matches run beyond midnight; only the match-data provider may confirm FT.

    $matchQuery = MatchGame::query()
        ->where('status', '!=', 'finished')
        ->whereNull('api_fixture_id')
        ->whereNotNull('starts_at')
        ->whereNotNull('stream_url')
        ->where('starts_at', '<=', $now);

    // During the first deployment, the migration may not have run yet.
    // Once present, exclude matches already linked to SportAPI from the 0-0 fallback.
    if (Schema::hasColumn('match_games', 'sportapi_fixture_id')) {
        $matchQuery->whereNull('sportapi_fixture_id');
    }

    $matches = $matchQuery->get();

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
            // Fill missing scores without overwriting a score already supplied by API-Football.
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


// Return all LIVE FootLive matches so the KoraFor linker can match them
// directly against SirTV's public match cards (including cards without a stream URL).
Route::get('/bot/korafor-candidates', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = MatchGame::query()
        ->with(['homeTeam', 'awayTeam'])
        ->whereNotNull('starts_at')
        ->whereBetween('starts_at', [now()->subHours(48), now()])
        ->where(function ($eligible) {
            $eligible->whereNotNull('stream_url')
                ->orWhereNotNull('korafor_match_id');
        })
        ->where(function ($notFinished) {
            $notFinished->whereNull('status')
                ->orWhere('status', '!=', 'finished');
        })
        ->orderBy('starts_at')
        ->get();

    return response()->json([
        'status' => 'success',
        'count' => $matches->count(),
        'matches' => $matches->map(fn ($match) => [
            'match_game_id' => $match->id,
            'home_team_name' => $match->homeTeam?->name,
            'away_team_name' => $match->awayTeam?->name,
            'home_team_logo' => $match->homeTeam?->logo,
            'away_team_logo' => $match->awayTeam?->logo,
            'korafor_match_id' => $match->korafor_match_id,
        ])->values(),
    ]);
});

// Save the exact KoraFor ID exposed by the matching SirTV card (?m=...).
Route::post('/bot/save-korafor-id', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer', 'min:1'],
        'korafor_match_id' => ['required', 'integer', 'min:1'],
    ]);

    $match = MatchGame::findOrFail($data['match_game_id']);
    if (
        $match->status === 'finished'
        || !$match->starts_at
        || $match->starts_at->gt(now())
        || empty($match->stream_url)
    ) {
        return response()->json(['status' => 'skipped', 'message' => 'Match is not eligible for KoraFor linking.'], 409);
    }

    $match->korafor_match_id = $data['korafor_match_id'];
    $match->save();

    return response()->json([
        'status' => 'success',
        'match_game_id' => $match->id,
        'korafor_match_id' => $match->korafor_match_id,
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
        // Apply pending migrations before KoraFor polling so its match-data columns
        // exist even when the host has no deploy terminal.
        $migrationExitCode = Artisan::call('migrate', ['--force' => true, '--isolated' => true]);
        $migrationOutput = trim(Artisan::output());

        if ($migrationExitCode !== 0) {
            return response()->json([
                'status' => 'migration_failed',
                'message' => 'Database migrations failed; scheduled jobs were not started.',
                'migration_output' => $migrationOutput,
            ], 500);
        }

        // KoraFor remains authoritative for live status; API-Football is used
        // separately to enrich stored Arabic player names with their original English names.
        $jobs = [
            'footlive:update-korafor',
            'footlive:backfill-english-player-names --all',
        ];

        $results = [];

        foreach ($jobs as $command) {
            $exitCode = Artisan::call($command);
            $output = Artisan::output();
            $results[$command] = [
                'exit_code' => $exitCode,
                'output' => trim($output),
            ];
        }

        $failed = collect($results)->contains(
            fn ($result) => $result['exit_code'] !== 0
        );

        return response()->json([
            'status' => $failed ? 'partial_failure' : 'success',
            'message' => $failed
                ? 'One or more scheduled jobs failed'
                : 'All scheduled jobs executed',
            'jobs' => $results,
            'time' => now()->toIso8601String(),
        ], $failed ? 500 : 200);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'status' => 'error',
            'message' => 'Scheduled jobs execution failed',
            'error' => config('app.debug') ? $e->getMessage() : null,
        ], 500);
    }
});
