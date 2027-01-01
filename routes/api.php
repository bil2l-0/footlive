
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
        ->with(['competition', 'homeTeam', 'awayTeam'])
        // Re-check every active fixture, including matches that already have a
        // Clean Player URL. Existing embed links can point to an old fixture ID
        // or an obsolete route, so the bot must refresh them from ready-streams.
        ->whereNotNull('starts_at')
        ->whereBetween('starts_at', [
            now()->subHours(4),
            now()->addMinutes(20),
        ])
        ->where(function ($query) {
            $query->whereNull('status')
                ->orWhere('status', '!=', 'finished');
        })
        // Botola Pro is handled only by the official SNRT/Arryadia stream bot.
        ->whereDoesntHave('competition', function ($competition) {
            $competition->where(function ($names) {
                $names->where('name', 'like', '%Botola Pro%')
                    ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                    ->orWhere('name', 'like', '%البطولة الاحترافية%');
            });
        })
        ->orderBy('starts_at')
        ->get();

    return response()->json([
        'status' => 'success',
        'count' => $matches->count(),
        'matches' => $matches->map(function ($match) {
            return [
                'match_game_id' => $match->id,
                'competition_name' => $match->competition?->name,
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

// Save a Clean Player embed URL discovered by the Clean Player service.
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

    $validCleanPlayerUrl =
        ($parsed['scheme'] ?? '') === 'https'
        && $host === 'clean-player.enzonic.dev'
        && preg_match('#^/embed/m-\d+/?$#', $path)
        && empty($parsed['query'])
        && empty($parsed['fragment']);

    if (!$validCleanPlayerUrl) {
        return response()->json([
            'status' => 'error',
            'message' => 'Stream URL must be a Clean Player embed URL.',
        ], 422);
    }

    $match = MatchGame::findOrFail($data['match_game_id']);

    $nowUtc = now('UTC');
    $kickoffUtc = $match->starts_at?->copy()->utc();

    // A stale/incorrect FT status must not block a fixture whose kickoff is still in the future.
    if (
        $match->status === 'finished'
        && (!$kickoffUtc || $kickoffUtc->lte($nowUtc))
    ) {
        return response()->json([
            'status' => 'finished',
            'message' => 'Match has already finished; player URL was not saved.',
            'match_game_id' => $match->id,
        ], 409);
    }

    // Store only the Clean Player embed URL. The SirTV source stays inside Clean Player.
    $match->stream_url = $url;

    // Finding a stream does NOT mean the match has started.
    // Keep future fixtures scheduled / starting_soon and never publish a pre-kickoff score.
    if (!$kickoffUtc || $kickoffUtc->gt($nowUtc)) {
        $match->status = (
            $kickoffUtc && $kickoffUtc->lte($nowUtc->copy()->addMinutes(15))
        ) ? 'starting_soon' : 'scheduled';

        // Clear any false FT/live score previously written before kickoff.
        $match->home_score = null;
        $match->away_score = null;
        $match->live_minute = null;
        $match->ended_at = null;
        $match->finished_at = null;
    } else {
        $match->status = 'live';
        $match->home_score ??= 0;
        $match->away_score ??= 0;
    }

    $match->save();

    return response()->json([
        'status' => 'success',
        'message' => 'Clean Player embed URL saved; match status follows its scheduled kickoff.',
        'match_game_id' => $match->id,
        'match_status' => $match->status,
        'stream_saved' => true,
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
        ->where('starts_at', '<=', $now)
        ->where(function ($streamOrBotola) {
            $streamOrBotola->whereNotNull('stream_url')
                ->orWhereHas('competition', function ($competition) {
                    $competition->where(function ($names) {
                        $names->where('name', 'like', '%Botola Pro%')
                            ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                            ->orWhere('name', 'like', '%البطولة الاحترافية%');
                    });
                });
        });

    // During the first deployment, the migration may not have run yet.
    // Once present, exclude matches already linked to SportAPI from the 0-0 fallback.
    if (Schema::hasColumn('match_games', 'sportapi_fixture_id')) {
        $matchQuery->whereNull('sportapi_fixture_id');
    }

    // A match with a ready stream enters starting_soon only in the final
    // 15 minutes before kickoff. Earlier matches remain scheduled.
    $upcomingMatches = MatchGame::query()
        ->whereHas('competition', function ($competition) {
            $competition->where(function ($names) {
                $names->where('name', 'like', '%Botola Pro%')
                    ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                    ->orWhere('name', 'like', '%البطولة الاحترافية%');
            });
        })
        ->whereNotIn('status', ['finished', 'live'])
        ->whereNull('api_fixture_id')
        ->whereNotNull('starts_at')
        ->where('starts_at', '>', $now)
        ->where('starts_at', '<=', $now->copy()->addMinutes(15));

    if (Schema::hasColumn('match_games', 'sportapi_fixture_id')) {
        $upcomingMatches->whereNull('sportapi_fixture_id');
    }

    $startingSoon = 0;
    foreach ($upcomingMatches->get() as $match) {
        if ($match->status !== 'starting_soon') {
            $match->status = 'starting_soon';
            $match->save();
            $startingSoon++;
        }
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
        'starting_soon' => $startingSoon,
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
        ->whereBetween('starts_at', [now()->subHours(48), now()->addHours(48)])
        // Do not require stream_url here: match data and player links are independent.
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
            'starts_at' => $match->starts_at?->copy()->utc()->toIso8601String(),
        ])->values(),
    ]);
});

// Remove legacy Clean Player URLs from Botola Pro fixtures before official SNRT lookup.
Route::post('/bot/clear-botola-clean-player-streams', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = MatchGame::query()
        ->whereHas('competition', function ($competition) {
            $competition->where(function ($names) {
                $names->where('name', 'like', '%Botola Pro%')
                    ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                    ->orWhere('name', 'like', '%البطولة الاحترافية%');
            });
        })
        ->whereNotNull('stream_url')
        ->get();

    $cleared = 0;
    foreach ($matches as $match) {
        $host = strtolower((string) parse_url($match->stream_url, PHP_URL_HOST));
        // Botola is restricted to the official EasyBroadcast player embedded by SNRT Live.
        if ($host !== 'snrt.player.easybroadcast.io') {
            $match->stream_url = null;
            $match->save();
            $cleared++;
        }
    }

    return response()->json(['status' => 'success', 'cleared' => $cleared]);
});

// Official SNRT/Arryadia stream candidates: Botola Pro only.
Route::get('/bot/botola-stream-candidates', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $matches = MatchGame::query()
        ->with(['competition', 'homeTeam', 'awayTeam'])
        ->whereHas('competition', function ($competition) {
            $competition->where(function ($names) {
                $names->where('name', 'like', '%Botola Pro%')
                    ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                    ->orWhere('name', 'like', '%البطولة الاحترافية%');
            });
        })
        ->whereNotNull('starts_at')
        ->whereBetween('starts_at', [now()->subHours(4), now()->addHours(36)])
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
            'competition_name' => $match->competition?->name,
            'home_team_name' => $match->homeTeam?->name,
            'away_team_name' => $match->awayTeam?->name,
            'starts_at' => $match->starts_at,
            'stream_url' => $match->stream_url,
        ])->values(),
    ]);
});

// Save only a stream embedded or published by SNRT/Arryadia for a Botola Pro fixture.
Route::post('/bot/save-botola-snrt-stream', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer', 'min:1'],
        'stream_url' => ['required', 'url', 'max:2000'],
        'source_page_url' => ['required', 'url', 'max:2000'],
    ]);

    $source = parse_url($data['source_page_url']);
    $sourceHost = strtolower($source['host'] ?? '');
    $isOfficialArryadiaPage = $sourceHost === 'snrtlive.ma'
        && ($source['path'] ?? '') === '/fr/arryadia';
    if (!$isOfficialArryadiaPage || ($source['scheme'] ?? '') !== 'https') {
        return response()->json(['status' => 'error', 'message' => 'Source page must be the official SNRT Live Arryadia page.'], 422);
    }

    $stream = parse_url($data['stream_url']);
    $streamHost = strtolower($stream['host'] ?? '');
    $streamPath = $stream['path'] ?? '';
    $isOfficialEasyBroadcastEmbed = $streamHost === 'snrt.player.easybroadcast.io'
        && preg_match('#^/events/[A-Za-z0-9_-]+/?$#', $streamPath);

    if (($stream['scheme'] ?? '') !== 'https' || !$isOfficialEasyBroadcastEmbed) {
        return response()->json(['status' => 'error', 'message' => 'Stream URL must be the EasyBroadcast event embedded by official SNRT Live Arryadia.'], 422);
    }

    $match = MatchGame::query()
        ->with('competition')
        ->whereKey($data['match_game_id'])
        ->whereHas('competition', function ($competition) {
            $competition->where(function ($names) {
                $names->where('name', 'like', '%Botola Pro%')
                    ->orWhere('name', 'like', '%الدوري الوطني الاحترافي%')
                    ->orWhere('name', 'like', '%البطولة الاحترافية%');
            });
        })
        ->firstOrFail();

    if ($match->status === 'finished' || !$match->starts_at
        || $match->starts_at->lt(now()->subHours(4))
        || $match->starts_at->gt(now()->addHours(36))) {
        return response()->json(['status' => 'skipped', 'message' => 'Botola fixture is finished or outside the active search window.'], 409);
    }

    $match->stream_url = $data['stream_url'];
    $match->save();

    return response()->json([
        'status' => 'success',
        'message' => 'Official SNRT Live Arryadia EasyBroadcast player saved for Botola Pro.',
        'match_game_id' => $match->id,
        'match_status' => $match->status,
        'stream_saved' => true,
    ]);
});

// Save the exact KoraFor ID exposed by the matching SirTV card (?m=...).
Route::post('/bot/save-korafor-id', function (Request $request) use ($authenticateBot) {
    if (!$authenticateBot($request)) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = $request->validate([
        'match_game_id' => ['required', 'integer', 'min:1'],
        // Null explicitly clears a verified-stale link; never keep polling a wrong fixture.
        'korafor_match_id' => ['nullable', 'integer', 'min:1'],
        'korafor_reversed' => ['sometimes', 'boolean'],
    ]);

    $match = MatchGame::findOrFail($data['match_game_id']);
    if (
        $match->status === 'finished'
        || !$match->starts_at
        || $match->starts_at->gt(now()->addHours(48))
    ) {
        return response()->json(['status' => 'skipped', 'message' => 'Match is outside the 48-hour KoraFor linking window.'], 409);
    }

    $match->korafor_match_id = $data['korafor_match_id'];
    if ($data['korafor_match_id'] !== null) {
        $match->korafor_link_verified_at = now();
        $match->korafor_reversed = (bool) ($data['korafor_reversed'] ?? false);
    } else {
        $match->korafor_link_verified_at = null;
        $match->korafor_reversed = false;
    }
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
        // Register these two commands explicitly in the HTTP scheduler request.
        // This is a production-safe fallback if the host's cached Artisan command
        // discovery does not load app/Console/Commands from bootstrap/app.php.
        $consoleKernel = app(\Illuminate\Contracts\Console\Kernel::class);
        $consoleKernel->registerCommand(app(\App\Console\Commands\UpdateKoraForMatches::class));
        $consoleKernel->registerCommand(app(\App\Console\Commands\BackfillEnglishPlayerNames::class));

        // Database migrations are deployment work and are not available from
        // this HTTP console kernel. Register and run only the two bot commands.
        // KoraFor is the single source of truth for scores, status, lineups,
        // statistics and events. Do not run the legacy SportAPI/API-Football
        // statistics command here: it is disabled and makes this endpoint return HTTP 500.
        // Keep command names separate from their arguments. Artisan::call()
        // does not parse shell-style arguments appended to the command string.
        $jobs = [
            [
                'name' => 'footlive:update-korafor',
                'arguments' => [],
            ],
            // Optional enrichment only; safely skips when API-Football is not configured.
            [
                'name' => 'footlive:backfill-english-player-names',
                'arguments' => ['--all' => true],
            ],
        ];

        $results = [];

        foreach ($jobs as $job) {
            $commandName = $job['name'];
            $exitCode = $consoleKernel->call($commandName, $job['arguments']);
            $output = $consoleKernel->output();
            $results[$commandName] = [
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
            // This endpoint is protected by the private FOOTLIVE_BOT_TOKEN.
            // Return the exception class and message so GitHub Actions can expose
            // the actual production failure instead of an opaque HTTP 500.
            'error_type' => get_class($e),
            'error' => $e->getMessage(),
        ], 500);
    }
});
