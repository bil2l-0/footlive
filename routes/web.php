
<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Models\MatchGame;

use App\Http\Controllers\CompetitionPageController;
use App\Http\Controllers\MatchPageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\MatchGameController;
use App\Http\Controllers\CompetitionListController;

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

// صفحة المباراة والبث (الرابط القديم)
Route::get('/match/{match}', [MatchPageController::class, 'show'])
    ->name('match.show');

// رابط المشاهدة الخاص بـ FootLive
Route::get('/watch/{match}', [MatchPageController::class, 'show'])
    ->name('match.watch');

// إدارة المباريات فقط
Route::prefix('admin')
    ->name('admin.')
    ->middleware('admin')
    ->group(function () {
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
