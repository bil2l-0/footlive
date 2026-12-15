<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\MatchGame;
use App\Models\Competition;
use App\Models\Team;
use App\Models\PendingMatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MatchGameController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        // By default show every match scheduled for today.
        // Previous/Next navigate through any calendar date, not only yesterday/tomorrow.
        $date = isset($validated['date'])
            ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $validated['date'])
            : now();

        $date = $date->startOfDay();

        $matches = MatchGame::with([
            'competition',
            'homeTeam',
            'awayTeam'
        ])
            ->whereDate('starts_at', $date->toDateString())
            ->orderByRaw("CASE
                WHEN status = 'live' THEN 0
                WHEN status = 'scheduled' THEN 1
                WHEN status = 'starting_soon' THEN 2
                WHEN status = 'finished' THEN 3
                ELSE 4
            END")
            ->orderBy('starts_at')
            ->get();

        $dayLabel = $date->isToday()
            ? 'مباريات اليوم'
            : 'مباريات يوم ' . $date->format('Y-m-d');

        return view('admin.matches.index', compact('matches', 'dayLabel', 'date'));
    }

    public function create()
    {
        $competitions = Competition::where('is_active', true)
            ->orderBy('name')
            ->get();

        $teams = Team::orderBy('name')->get();

        return view('admin.matches.create', compact('competitions', 'teams'));
    }

    private function determineStatus(
        ?string $streamUrl,
        $startsAt,
        string $requestedStatus
    ): string {
        if ($requestedStatus === 'finished') {
            return 'finished';
        }

        if (empty($streamUrl)) {
            return 'scheduled';
        }

        if ($startsAt && now()->greaterThanOrEqualTo($startsAt)) {
            return 'live';
        }

        return 'scheduled';
    }

    public function store(Request $request)
    {
        $request->merge([
            'stream_url' => trim((string) $request->input('stream_url')) ?: null,
        ]);

        $validated = $request->validate([
            'competition_name' => 'nullable|string|max:255',
            'competition_logo' => 'nullable|url|max:2048',
            'competition_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'home_team_name' => 'required|string|max:255',
            'home_team_logo' => 'nullable|url|max:2048',
            'home_team_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'away_team_name' => 'required|string|max:255|different:home_team_name',
            'away_team_logo' => 'nullable|url|max:2048',
            'away_team_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'starts_at' => 'required|date',
            'status' => ['required', Rule::in(['scheduled', 'starting_soon', 'live', 'finished'])],
            'home_score' => 'nullable|integer|min:0|max:65535',
            'away_score' => 'nullable|integer|min:0|max:65535',
            'stream_url' => 'nullable|url|max:2048',
            'stream_file' => 'nullable|file|mimes:mp4,webm,mov|max:204800',
        ]);

        $competitionLogo = $validated['competition_logo'] ?? null;
        $homeTeamLogo = $validated['home_team_logo'] ?? null;
        $awayTeamLogo = $validated['away_team_logo'] ?? null;

        if ($request->hasFile('competition_logo_file')) {
            $path = $request->file('competition_logo_file')->store('competition-logos', 'public');
            $competitionLogo = Storage::disk('public')->url($path);
        }
        if ($request->hasFile('home_team_logo_file')) {
            $path = $request->file('home_team_logo_file')->store('team-logos', 'public');
            $homeTeamLogo = Storage::disk('public')->url($path);
        }
        if ($request->hasFile('away_team_logo_file')) {
            $path = $request->file('away_team_logo_file')->store('team-logos', 'public');
            $awayTeamLogo = Storage::disk('public')->url($path);
        }

        $streamUrl = $validated['stream_url'] ?? null;

        if ($request->hasFile('stream_file')) {
            $path = $request->file('stream_file')->store('matches', 'public');
            $streamUrl = Storage::disk('public')->url($path);
        }

        DB::transaction(function () use ($validated, $streamUrl, $competitionLogo, $homeTeamLogo, $awayTeamLogo) {
            $competition = null;

            if (!empty($validated['competition_name'])) {
                $competition = Competition::firstOrCreate(
                    ['name' => trim($validated['competition_name'])],
                    [
                        'logo' => $competitionLogo ?? null,
                        'is_active' => true,
                    ]
                );

                if (!empty($competitionLogo)) {
                    $competition->update([
                        'logo' => $competitionLogo
                    ]);
                }
            }

            $homeTeam = Team::firstOrCreate(
                ['name' => trim($validated['home_team_name'])],
                ['logo' => $homeTeamLogo ?? null]
            );

            if (!empty($homeTeamLogo)) {
                $homeTeam->update([
                    'logo' => $homeTeamLogo
                ]);
            }

            $awayTeam = Team::firstOrCreate(
                ['name' => trim($validated['away_team_name'])],
                ['logo' => $awayTeamLogo ?? null]
            );

            if (!empty($awayTeamLogo)) {
                $awayTeam->update([
                    'logo' => $awayTeamLogo
                ]);
            }

            $status = $this->determineStatus(
                $streamUrl,
                $validated['starts_at'],
                $validated['status']
            );

            $homeScore = $validated['home_score'] ?? null;
            $awayScore = $validated['away_score'] ?? null;

            if ($status === 'live') {
                $homeScore ??= 0;
                $awayScore ??= 0;
            }

            MatchGame::create([
                'competition_id' => $competition?->id,
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'starts_at' => $validated['starts_at'],
                'status' => $status,
                'home_score' => $homeScore,
                'away_score' => $awayScore,
                'stream_url' => $streamUrl,
            ]);
        });

        return redirect()->route('admin.matches.index')
            ->with('success', 'تمت إضافة المباراة بنجاح');
    }

    public function show(MatchGame $match)
    {
        return redirect()->route('admin.matches.edit', $match);
    }

    public function edit(MatchGame $match)
    {
        $competitions = Competition::orderBy('name')->get();
        $teams = Team::orderBy('name')->get();

        return view('admin.matches.edit', compact(
            'match',
            'competitions',
            'teams'
        ));
    }

    public function update(Request $request, MatchGame $match)
    {
        $request->merge([
            'stream_url' => trim((string) $request->input('stream_url')) ?: null,
        ]);

        $validated = $request->validate([
            'competition_name' => 'nullable|string|max:255',
            'competition_logo' => 'nullable|url|max:2048',
            'competition_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'home_team_name' => 'required|string|max:255',
            'home_team_logo' => 'nullable|url|max:2048',
            'home_team_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'away_team_name' => 'required|string|max:255|different:home_team_name',
            'away_team_logo' => 'nullable|url|max:2048',
            'away_team_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'starts_at' => 'required|date',
            'status' => ['required', Rule::in(['scheduled', 'starting_soon', 'live', 'finished'])],
            'home_score' => 'nullable|integer|min:0|max:65535',
            'away_score' => 'nullable|integer|min:0|max:65535',
            'stream_url' => 'nullable|url|max:2048',
            'stream_file' => 'nullable|file|mimes:mp4,webm,mov|max:204800',
        ]);

        $competitionLogo = $validated['competition_logo'] ?? null;
        $homeTeamLogo = $validated['home_team_logo'] ?? null;
        $awayTeamLogo = $validated['away_team_logo'] ?? null;

        if ($request->hasFile('competition_logo_file')) {
            $path = $request->file('competition_logo_file')->store('competition-logos', 'public');
            $competitionLogo = Storage::disk('public')->url($path);
        }
        if ($request->hasFile('home_team_logo_file')) {
            $path = $request->file('home_team_logo_file')->store('team-logos', 'public');
            $homeTeamLogo = Storage::disk('public')->url($path);
        }
        if ($request->hasFile('away_team_logo_file')) {
            $path = $request->file('away_team_logo_file')->store('team-logos', 'public');
            $awayTeamLogo = Storage::disk('public')->url($path);
        }

        $streamUrl = $validated['stream_url'] ?? null;

        if ($request->hasFile('stream_file')) {
            $path = $request->file('stream_file')->store('matches', 'public');
            $streamUrl = Storage::disk('public')->url($path);
        }

        DB::transaction(function () use ($validated, $match, $streamUrl, $competitionLogo, $homeTeamLogo, $awayTeamLogo) {
            $competition = null;

            if (!empty($validated['competition_name'])) {
                $competition = Competition::firstOrCreate(
                    ['name' => trim($validated['competition_name'])],
                    [
                        'logo' => $competitionLogo ?? null,
                        'is_active' => true,
                    ]
                );

                if (!empty($competitionLogo)) {
                    $competition->update([
                        'logo' => $competitionLogo
                    ]);
                }
            }

            $homeTeam = Team::firstOrCreate(
                ['name' => trim($validated['home_team_name'])],
                ['logo' => $homeTeamLogo ?? null]
            );

            if (!empty($homeTeamLogo)) {
                $homeTeam->update([
                    'logo' => $homeTeamLogo
                ]);
            }

            $awayTeam = Team::firstOrCreate(
                ['name' => trim($validated['away_team_name'])],
                ['logo' => $awayTeamLogo ?? null]
            );

            if (!empty($awayTeamLogo)) {
                $awayTeam->update([
                    'logo' => $awayTeamLogo
                ]);
            }

            $status = $this->determineStatus(
                $streamUrl,
                $validated['starts_at'],
                $validated['status']
            );

            $homeScore = $validated['home_score'] ?? null;
            $awayScore = $validated['away_score'] ?? null;

            if ($status === 'live') {
                $homeScore ??= 0;
                $awayScore ??= 0;
            }

            $match->update([
                'competition_id' => $competition?->id,
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'starts_at' => $validated['starts_at'],
                'status' => $status,
                'home_score' => $homeScore,
                'away_score' => $awayScore,
                'stream_url' => $streamUrl,
            ]);
        });

        return redirect()->route('admin.matches.index')
            ->with('success', 'تم تحديث المباراة بنجاح');
    }

    public function destroy(MatchGame $match)
    {
        DB::transaction(function () use ($match) {
            PendingMatch::where('match_game_id', $match->id)
                ->update([
                    'review_status' => 'pending',
                    'match_game_id' => null,
                    'approved_at' => null,
                ]);

            $match->delete();
        });

        return redirect()->route('admin.matches.index')
            ->with('success', 'تم حذف المباراة وإرجاعها إلى Pending Matches');
    }
}
