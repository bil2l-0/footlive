
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Services\TvsiirMatchImporter;

$authenticateBot = function (Request $request): bool {
    $token = config('services.footlive.bot_token');

    return !empty($token)
        && hash_equals($token, (string) $request->bearerToken());
};

// اختبار الاتصال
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

// تشغيل استيراد المباريات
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
