
<?php

use Illuminate\Support\Facades\Route;
use App\Models\Competition;

use App\Http\Controllers\CompetitionPageController;
use App\Http\Controllers\MatchPageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\CompetitionController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\MatchGameController;

// الصفحة الرئيسية للزوار
Route::get('/', function () {

    $today = now()->toDateString();

    $competitions = Competition::where('is_active', true)
        ->whereHas('matches', function ($query) use ($today) {
            $query->whereDate('starts_at', $today);
        })
        ->withCount([
            'matches' => function ($query) use ($today) {
                $query->whereDate('starts_at', $today);
            }
        ])
        ->get();

    return view('home', compact('competitions'));

});

// صفحة البطولة
Route::get('/competition/{competition}', [CompetitionPageController::class, 'show'])
    ->name('competition.show');

// صفحة المباراة والبث
Route::get('/match/{match}', [MatchPageController::class, 'show'])
    ->name('match.show');

// صفحات الإدارة المحمية
Route::prefix('admin')
    ->name('admin.')
    ->middleware('admin')
    ->group(function () {

        Route::resource('competitions', CompetitionController::class);

        Route::resource('teams', TeamController::class);

        Route::resource('matches', MatchGameController::class);

    });
// تسجيل الدخول
Route::get('/login', [LoginController::class, 'showLogin'])
    ->name('login');

Route::post('/login', [LoginController::class, 'login'])
    ->name('login.submit');

// تسجيل الخروج
Route::post('/logout', [LoginController::class, 'logout'])
    ->name('logout');