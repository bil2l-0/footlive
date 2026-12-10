<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PendingMatch;
use App\Models\MatchGame;
use App\Models\Competition;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PendingMatchController extends Controller
{
    public function index()
    {
        $matches = PendingMatch::where('review_status', 'pending')
            ->orderBy('starts_at')
            ->paginate(20);

        return view('admin.pending-matches.index', compact('matches'));
    }

    private function normalizeName($name)
    {
        return Str::lower(
            preg_replace('/[^a-z0-9]/i', '', Str::ascii(trim($name)))
        );
    }

    private function findOrCreateTeam($name, $logo)
    {
        $normalized = $this->normalizeName($name);

        $aliases = [
    'realmadridcf' => 'realmadrid',
    'barcafc' => 'barcelona',
    'fcbarcelona' => 'barcelona',
    'manchestercityfc' => 'manchestercity',
    'raja' => 'rajaca',
    'rajasports' => 'rajaca',
    'wydad' => 'wydadac',
    'juventusfc' => 'juventus',
    'petrojetfc' => 'petrojet',
    'pyramidsfc' => 'pyramids',
    'associationsale' => 'sla',
];

        $normalized = $aliases[$normalized] ?? $normalized;

        foreach (Team::all() as $team) {
            $existing = $this->normalizeName($team->name);
            $existing = $aliases[$existing] ?? $existing;

            if ($existing === $normalized) {
                if (!$team->logo && $logo) {
                    $team->update(['logo' => $logo]);
                }

                return $team;
            }
        }

        return Team::create([
            'name' => $name,
            'logo' => $logo,
        ]);
    }

    private function findOrCreateCompetition($name, $logo)
    {
        $normalized = $this->normalizeName($name);

        foreach (Competition::all() as $competition) {
            if ($this->normalizeName($competition->name) === $normalized) {
                if (!$competition->logo && $logo) {
                    $competition->update(['logo' => $logo]);
                }

                return $competition;
            }
        }

        return Competition::create([
            'name' => $name,
            'logo' => $logo,
            'is_active' => true,
        ]);
    }

    public function approve(PendingMatch $pendingMatch)
    {
        if ($pendingMatch->review_status !== 'pending') {
            return back()->with('error', 'هذه المباراة تمت مراجعتها من قبل.');
        }

        DB::transaction(function () use ($pendingMatch) {
            $competition = null;

            if ($pendingMatch->competition_name) {
                $competition = $this->findOrCreateCompetition(
                    $pendingMatch->competition_name,
                    $pendingMatch->competition_logo
                );
            }

            $homeTeam = $this->findOrCreateTeam(
                $pendingMatch->home_team_name,
                $pendingMatch->home_team_logo
            );

            $awayTeam = $this->findOrCreateTeam(
                $pendingMatch->away_team_name,
                $pendingMatch->away_team_logo
            );

            $match = MatchGame::firstOrCreate(
                ['external_id' => $pendingMatch->external_id],
                [
                    'competition_id' => $competition?->id,
                    'home_team_id' => $homeTeam->id,
                    'away_team_id' => $awayTeam->id,
                    'starts_at' => $pendingMatch->starts_at,
                    'status' => 'scheduled',
                ]
            );

            $pendingMatch->update([
                'review_status' => 'approved',
                'match_game_id' => $match->id,
                'approved_at' => now(),
            ]);
        });

        return redirect()->route('admin.pending-matches.index')
            ->with('success', 'تمت الموافقة على المباراة وإضافتها بنجاح.');
    }

    public function reject(PendingMatch $pendingMatch)
    {
        if ($pendingMatch->review_status !== 'pending') {
            return back()->with('error', 'هذه المباراة تمت مراجعتها من قبل.');
        }

        $pendingMatch->update([
            'review_status' => 'rejected',
        ]);

        return redirect()->route('admin.pending-matches.index')
            ->with('success', 'تم رفض المباراة.');
    }
}
