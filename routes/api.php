
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Hash;
use App\Models\PendingMatch;
use App\Models\MatchGame;

Route::post('/bot/heartbeat', function (Request $request) {

    $token = config('services.footlive.bot_token');

    if (!$token || !hash_equals($token, (string) $request->bearerToken())) {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    return response()->json([
        'status' => 'ok',
        'message' => 'FootLive bot connected',
        'time' => now()->toIso8601String(),
    ]);

});
