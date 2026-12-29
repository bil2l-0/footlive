<?php

namespace App\Http\Controllers;

use App\Models\MatchGame;
use App\Models\PendingMatch;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SystemPagesController extends Controller
{
    public function calendar(Request $request)
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $date = isset($validated['date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['date'])->startOfDay()
            : now()->startOfDay();

        $matches = MatchGame::with(['competition', 'homeTeam', 'awayTeam'])
            ->whereHas('competition', fn ($query) => $query->where('is_active', true))
            ->whereDate('starts_at', $date->toDateString())
            ->orderByRaw("CASE WHEN status = 'live' THEN 0 WHEN status = 'scheduled' THEN 1 WHEN status = 'starting_soon' THEN 2 WHEN status = 'finished' THEN 3 ELSE 4 END")
            ->orderBy('starts_at')
            ->get();

        return view('calendar', compact('date', 'matches'));
    }

    public function monitor()
    {
        $today = now()->toDateString();

        $stats = [
            'today' => MatchGame::whereDate('starts_at', $today)->count(),
            'live' => MatchGame::where('status', 'live')->count(),
            'scheduled' => MatchGame::whereIn('status', ['scheduled', 'starting_soon'])->count(),
            'finished' => MatchGame::where('status', 'finished')->count(),
            'with_stream' => MatchGame::whereNotNull('stream_url')->where('stream_url', '<>', '')->count(),
            'without_stream' => MatchGame::where(function ($query) {
                $query->whereNull('stream_url')->orWhere('stream_url', '');
            })->whereIn('status', ['scheduled', 'starting_soon', 'live'])->count(),
            'pending' => class_exists(PendingMatch::class) ? PendingMatch::where('review_status', 'pending')->count() : 0,
        ];

        $lastDataUpdate = MatchGame::whereNotNull('korafor_updated_at')->max('korafor_updated_at');
        $lastMatch = MatchGame::with(['competition', 'homeTeam', 'awayTeam'])
            ->orderByDesc('updated_at')
            ->first();

        return view('admin.monitor', compact('stats', 'lastDataUpdate', 'lastMatch'));
    }
}
