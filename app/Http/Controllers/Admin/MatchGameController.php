<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\MatchGame;
use App\Models\Competition;
use App\Models\Team;
use Illuminate\Http\Request;

class MatchGameController extends Controller
{
    public function index()
    {
        $matches = MatchGame::with([
            'competition',
            'homeTeam',
            'awayTeam'
        ])->latest('starts_at')->paginate(10);

        return view('admin.matches.index', compact('matches'));
    }

    public function create()
    {
        $competitions = Competition::where('is_active', true)->get();
        $teams = Team::orderBy('name')->get();

        return view('admin.matches.create', compact(
            'competitions',
            'teams'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'competition_id' => 'nullable|exists:competitions,id',
            'home_team_id' => 'required|exists:teams,id|different:away_team_id',
            'away_team_id' => 'required|exists:teams,id',
            'starts_at' => 'required|date',
            'status' => 'required|in:scheduled,live,finished',
            'home_score' => 'nullable|integer|min:0',
            'away_score' => 'nullable|integer|min:0',
            'stream_url' => 'nullable|url|max:2048',
        ]);

        MatchGame::create($validated);

        return redirect()->route('admin.matches.index')
            ->with('success', 'تمت إضافة المباراة بنجاح');
    }

    public function show(MatchGame $match)
    {
        return redirect()->route('admin.matches.edit', $match);
    }

    public function edit(MatchGame $match)
    {
        $competitions = Competition::all();
        $teams = Team::orderBy('name')->get();

        return view('admin.matches.edit', compact(
            'match',
            'competitions',
            'teams'
        ));
    }

    public function update(Request $request, MatchGame $match)
    {
        $validated = $request->validate([
            'competition_id' => 'nullable|exists:competitions,id',
            'home_team_id' => 'required|exists:teams,id|different:away_team_id',
            'away_team_id' => 'required|exists:teams,id',
            'starts_at' => 'required|date',
            'status' => 'required|in:scheduled,live,finished',
            'home_score' => 'nullable|integer|min:0',
            'away_score' => 'nullable|integer|min:0',
            'stream_url' => 'nullable|url|max:2048',
        ]);

        $match->update($validated);

        return redirect()->route('admin.matches.index')
            ->with('success', 'تم تحديث المباراة بنجاح');
    }

    public function destroy(MatchGame $match)
    {
        $match->delete();

        return redirect()->route('admin.matches.index')
            ->with('success', 'تم حذف المباراة بنجاح');
    }
}
