<?php

namespace App\Http\Controllers;
use App\Models\MatchGame;

class MatchPageController extends Controller
{
    public function show(MatchGame $match)
    {
        $match->load([
            'competition',
            'homeTeam',
            'awayTeam'
        ]);

        return view('match-live', compact('match'));
    }
}
