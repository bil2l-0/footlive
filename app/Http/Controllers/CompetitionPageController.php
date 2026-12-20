<?php

namespace App\Http\Controllers;
use App\Models\Competition;

class CompetitionPageController extends Controller
{
    public function show(Competition $competition)
    {
        $today = now()->toDateString();

        $matches = $competition->matches()
            ->with(['homeTeam', 'awayTeam'])
            ->whereDate('starts_at', $today)
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhere('status', '!=', 'finished')
                    ->orWhere(function ($finished) {
                        $finished->where('status', 'finished')
                            ->where(function ($time) {
                                $time->whereNull('finished_at')
                                    ->orWhere('finished_at', '>=', now()->subMinutes(15));
                            })
                            ->where('finished_at', '>=', now()->subMinutes(15));
                    });
            })
            ->orderByRaw("
                CASE
                    WHEN status = 'live' THEN 1
                    WHEN status = 'scheduled' THEN 2
                    WHEN status = 'finished' THEN 3
                    ELSE 4
                END
            ")
            ->orderBy('starts_at')
            ->get();

        return view('competition-matches', compact(
            'competition',
            'matches'
        ));
    }
}