<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use App\Models\MatchGame;

use App\Http\Controllers\CompetitionPageController;
use App\Http\Controllers\MatchPageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\MatchGameController;
use App\Http\Controllers\Admin\PendingMatchController;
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
        ->orderByRaw("status = 'live' DESC")
        ->orderBy('starts_at')
        ->get();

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

        // إدارة المباريات العادية
        Route::resource('matches', MatchGameController::class);

        // Temporary admin-only diagnostics: show the latest statistics scheduler output.
        Route::get('/diagnostics/statistics-log', function () {
            $path = storage_path('logs/footlive-statistics-scheduler.log');

            if (!is_file($path) || !is_readable($path)) {
                return response(
                    "ملف التشخيص غير موجود أو غير قابل للقراءة بعد. انتظر تشغيل مهمة الإحصائيات التالية.",
                    404
                )->header('Content-Type', 'text/plain; charset=UTF-8');
            }

            $contents = file_get_contents($path);
            $contents = substr($contents === false ? '' : $contents, -30000);

            return response($contents !== '' ? $contents : 'ملف التشخيص فارغ حالياً.')
                ->header('Content-Type', 'text/plain; charset=UTF-8')
                ->header('Cache-Control', 'no-store, private');
        })->name('diagnostics.statistics-log');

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