<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use App\Models\MatchGame;

use App\Http\Controllers\CompetitionPageController;
use App\Http\Controllers\MatchPageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\MatchGameController;
use App\Http\Controllers\Admin\PendingMatchController;
use App\Http\Controllers\Admin\AiDoctorController;
use App\Http\Controllers\CompetitionListController;


// Serve uploaded public files even when the hosting platform has not created
// Laravel's public/storage symbolic link.
Route::get('/storage/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);
    abort_unless(
        str_starts_with($path, 'competition-logos/')
        || str_starts_with($path, 'team-logos/')
        || str_starts_with($path, 'matches/'),
        404
    );

    abort_unless(Storage::disk('public')->exists($path), 404);

    return Storage::disk('public')->response(
        $path,
        basename($path),
        ['Cache-Control' => 'public, max-age=86400'],
        'inline'
    );
})->where('path', '.*')->name('storage.public');

Route::get('/language/{locale}', function (string $locale, Request $request) {
    abort_unless(in_array($locale, ['ar', 'en'], true), 404);
    $request->session()->put('locale', $locale);
    return redirect()->back();
})->name('language.switch');

// الصفحة الرئيسية للزوار
Route::get('/', function (Request $request) {

    $day = in_array($request->query('day'), ['yesterday', 'tomorrow'])
        ? $request->query('day')
        : 'today';

    $date = match ($day) {
        'yesterday' => now()->subDay(),
        'tomorrow'  => now()->addDay(),
        default     => now(),
    };

    $matches = MatchGame::with(['competition', 'homeTeam', 'awayTeam'])
        ->whereHas('competition', fn ($q) => $q->where('is_active', true))
        ->whereDate('starts_at', $date)
        // Keep finished matches visible on today's page until the day changes.
        ->orderByRaw("status = 'live' DESC")
        ->orderBy('starts_at')
        ->get();

    // KoraFor is authoritative for the score. Reconcile the denormalized score
    // columns from the stored KoraFor payload before rendering homepage cards.
    // This prevents an old 0-0 written when the stream was first attached from
    // hiding the final/live score that is already visible on the match page.
    foreach ($matches as $match) {
        $koraGame = data_get($match->korafor_data, 'game', []);
        $koraHomeScore = data_get($koraGame, 'homeCompetitor.score');
        $koraAwayScore = data_get($koraGame, 'awayCompetitor.score');
        $matchStarted = $match->starts_at && $match->starts_at->lte(now());

        if (
            $matchStarted
            && is_numeric($koraHomeScore) && (int) $koraHomeScore >= 0
            && is_numeric($koraAwayScore) && (int) $koraAwayScore >= 0
        ) {
            $homeScore = (int) $koraHomeScore;
            $awayScore = (int) $koraAwayScore;

            if ((int) $match->home_score !== $homeScore || (int) $match->away_score !== $awayScore) {
                // Keep the homepage read-only; render the stored provider score without a write.
                $match->setAttribute('home_score', $homeScore);
                $match->setAttribute('away_score', $awayScore);
            }
        }

        // Read already-cached match events only; the homepage must not spend API requests.
        $cachedEvents = (int) $match->sportapi_fixture_id > 0
            ? Cache::get('sportapi_events_' . (int) $match->sportapi_fixture_id, [])
            : [];
        $scorers = ['home' => [], 'away' => []];
        foreach ((array) $cachedEvents as $event) {
            if (($event['type'] ?? '') !== 'Goal' || !empty($event['missed_penalty'])) continue;
            $teamName = mb_strtolower(trim((string) data_get($event, 'team.name', '')));
            $homeName = mb_strtolower(trim((string) $match->homeTeam?->name));
            $awayName = mb_strtolower(trim((string) $match->awayTeam?->name));
            $side = $teamName === $homeName ? 'home' : ($teamName === $awayName ? 'away' : null);
            if (!$side) continue;
            if (!empty($event['own_goal'])) $side = $side === 'home' ? 'away' : 'home';
            $playerName = trim((string) data_get($event, 'player.name', ''));
            if ($playerName === '') continue;
            $scorers[$side][$playerName] = ($scorers[$side][$playerName] ?? 0) + 1;
        }
        $match->setAttribute('goal_scorers', [
            'home' => collect($scorers['home'])->map(fn ($count, $name) => ['name' => $name, 'count' => $count])->values()->all(),
            'away' => collect($scorers['away'])->map(fn ($count, $name) => ['name' => $name, 'count' => $count])->values()->all(),
        ]);
    }

    return view('home', compact('matches', 'day'));
})->name('home');

// صفحة البطولات
Route::get('/competitions', [CompetitionListController::class, 'index'])
    ->name('competitions.index');

// صفحة البطولة
Route::get('/competition/{competition}', [CompetitionPageController::class, 'show'])
    ->name('competition.show');

// صفحة المباراة والبث
Route::get('/match/{match}', [MatchPageController::class, 'show'])
    ->name('match.show');

// رابط المشاهدة الخاص بـ FootLive
Route::get('/watch/{match}', [MatchPageController::class, 'show'])
    ->name('match.watch');

// إدارة المباريات والمباريات المعلقة
Route::prefix('admin')
    ->name('admin.')
    ->middleware('admin')
    ->group(function () {

        Route::get('/ai-doctor', [AiDoctorController::class, 'index'])->name('ai-doctor.index');
        Route::post('/ai-doctor/scan', [AiDoctorController::class, 'scan'])->middleware('throttle:3,1')->name('ai-doctor.scan');\n        Route::post('/ai-doctor/proposals/{proposal}/approve', [AiDoctorController::class, 'approve'])->middleware('throttle:10,1')->name('ai-doctor.proposals.approve');\n        Route::post('/ai-doctor/proposals/{proposal}/reject', [AiDoctorController::class, 'reject'])->middleware('throttle:10,1')->name('ai-doctor.proposals.reject');

        // إدارة المباريات العادية
        Route::resource('matches', MatchGameController::class);

        // عرض المباريات المعلقة
        Route::get('/pending-matches', [PendingMatchController::class, 'index'])
            ->name('pending-matches.index');

        // الموافقة على المباراة
        Route::post('/pending-matches/{pendingMatch}/approve', [PendingMatchController::class, 'approve'])
            ->name('pending-matches.approve');

        // رفض المباراة
        Route::post('/pending-matches/{pendingMatch}/reject', [PendingMatchController::class, 'reject'])
            ->name('pending-matches.reject');
    });

// تسجيل الدخول
Route::get('/login', [LoginController::class, 'showLogin'])
    ->name('login');

Route::post('/login', [LoginController::class, 'login'])
    ->name('login.submit');

// تسجيل الخروج
Route::post('/logout', [LoginController::class, 'logout'])
    ->name('logout');

// Temporary explicit admin-only diagnostics endpoint.
Route::get('/admin/statistics-log', function () {
    $path = storage_path('logs/footlive-statistics-scheduler.log');
    $logsDirectory = storage_path('logs');
    $exists = is_file($path);
    $readable = $exists && is_readable($path);
    $writable = is_dir($logsDirectory) && is_writable($logsDirectory);

    $output = [
        'ROUTE_OK: admin statistics diagnostics endpoint reached',
        'LOG_FILE_EXISTS: ' . ($exists ? 'yes' : 'no'),
        'LOG_FILE_READABLE: ' . ($readable ? 'yes' : 'no'),
        'LOG_DIRECTORY_WRITABLE: ' . ($writable ? 'yes' : 'no'),
        'LOG_FILE: ' . $path,
        '--- LOG CONTENT ---',
    ];

    if ($readable) {
        $contents = file_get_contents($path);
        $contents = substr($contents === false ? '' : $contents, -30000);
        $output[] = $contents !== '' ? $contents : '[Log file exists but is empty.]';
    } else {
        $output[] = '[The scheduler log file is not available yet. This endpoint is working; check the file and directory status above.]';
    }

    return response(implode("\n", $output), 200)
        ->header('Content-Type', 'text/plain; charset=UTF-8')
        ->header('Cache-Control', 'no-store, private');
})->middleware('admin')->name('admin.statistics-log');
