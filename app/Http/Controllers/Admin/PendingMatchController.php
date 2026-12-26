<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Services\ApiFootballService;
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
        // Preserve Arabic letters: Str::ascii() turns Arabic competition names
        // into an empty string, which made unrelated Arabic competitions collide.
        return mb_strtolower(
            preg_replace('/[^\\p{L}\\p{N}]/u', '', trim((string) $name)),
            'UTF-8'
        );
    }

    private function normalizeApiTeamName($name)
    {
        $name = $this->normalizeName($name);

        $aliases = [
            'realmadridcf' => 'realmadrid',
            'fcbarcelona' => 'barcelona',
            'barcafc' => 'barcelona',
            'manchestercityfc' => 'manchestercity',
            'juventusfc' => 'juventus',
            'petrojetfc' => 'petrojet',
            'alahlysc' => 'alahly',
            'acmilan' => 'acmilan',
        ];

        return $aliases[$name] ?? $name;
    }

    /**
     * البحث عن Fixture ID باستعمال ApiFootballService.
     */
    private function findApiFixtureId(
        PendingMatch $pendingMatch,
        ApiFootballService $apiFootball
    ): ?int {
        if (!$pendingMatch->starts_at) {
            return null;
        }

        $date = $pendingMatch->starts_at
            ->copy()
            ->timezone('Africa/Casablanca')
            ->toDateString();

        return $apiFootball->findFixtureIdForTeamsOnDate(
            $date,
            $pendingMatch->home_team_name,
            $pendingMatch->away_team_name,
            $pendingMatch->competition_name
        );
    }

    /**
     * البحث عن الفريق أو إنشاؤه.
     */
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
                $incomingHost = strtolower((string) parse_url((string) $logo, PHP_URL_HOST));
                $existingHost = strtolower((string) parse_url((string) $team->logo, PHP_URL_HOST));

                $incomingIsApiLogo = $incomingHost === 'media.api-sports.io'
                    || str_ends_with($incomingHost, '.api-sports.io');
                $existingIsApiLogo = $existingHost === 'media.api-sports.io'
                    || str_ends_with($existingHost, '.api-sports.io');

                // Keep the original SirTV/source crest when approving a pending
                // match. API-Football thumbnails can be softer at admin display
                // size, so they must not replace an existing source image.
                if ($logo && (
                    !$team->logo
                    || ($existingIsApiLogo && !$incomingIsApiLogo)
                )) {
                    $team->update([
                        'logo' => $logo,
                    ]);
                }

                return $team;
            }
        }

        return Team::create([
            'name' => $name,
            'logo' => $logo,
        ]);
    }

    /**
     * البحث عن البطولة أو إنشاؤها.
     */
    private function findOrCreateCompetition($name, $logo, $country = null, $countryFlag = null, $competitionType = null)
    {
        $normalized = $this->normalizeName($name);

        $competitionDetails = [
            'botolapro' => [
                'country' => 'morocco',
                'flag' => 'storage/competitions/flag-morocco.svg',
            ],
            'laliga' => [
                'country' => 'spain',
                'flag' => 'storage/competitions/flag-spain.svg',
                'logo' => 'https://media.api-sports.io/football/leagues/140.png',
            ],
            'premierleague' => [
                'country' => 'england',
                'flag' => 'storage/competitions/flag-england.svg',
                'logo' => 'https://media.api-sports.io/football/leagues/39.png',
            ],
            'seriea' => [
                'country' => 'italy',
                'flag' => 'storage/competitions/flag-italy.svg',
                'logo' => 'https://media.api-sports.io/football/leagues/135.png',
            ],
            'bundesliga' => [
                'country' => 'germany',
                'flag' => 'storage/competitions/flag-germany.svg',
                'logo' => 'https://media.api-sports.io/football/leagues/78.png',
            ],
            'ligue1' => [
                'country' => 'france',
                'flag' => 'storage/competitions/flag-france.svg',
                'logo' => 'https://media.api-sports.io/football/leagues/61.png',
            ],
            'primeiraliga' => [
                'country' => 'portugal',
                'logo' => 'https://media.api-sports.io/football/leagues/94.png',
            ],
            'eredivisie' => [
                'country' => 'netherlands',
                'logo' => 'https://media.api-sports.io/football/leagues/88.png',
            ],
            'egyptianpremierleague' => [
                'country' => 'egypt',
                'flag' => 'storage/competitions/flag-egypt.svg',
            ],

            'uefachampionsleague' => [
                'country' => null,
                'logo' => null,
            ],
            'uefaeuropaleague' => [
                'country' => null,
                'logo' => null,
            ],
            'uefaconferenceleague' => [
                'country' => null,
                'logo' => null,
            ],
            'fifaworldcup' => [
                'country' => null,
                'logo' => null,
            ],
            'africacupofnations' => [
                'country' => null,
                'logo' => null,
            ],
        ];

        $details = $competitionDetails[$normalized] ?? null;

        $country = $country ?: ($details['country'] ?? null);

        $competitionLogo = $logo ?: ($details['logo'] ?? null);
        $countryFlag = $countryFlag ?: ($details['flag'] ?? null);

        foreach (Competition::all() as $competition) {
            if ($this->normalizeName($competition->name) === $normalized) {

                $updates = [];

                // Refresh stale logos too; do not keep an old/wrong logo forever.
                $storedLogo = $competition->getRawOriginal('logo');
                if ($competitionLogo && $storedLogo !== $competitionLogo) {
                    $updates['logo'] = $competitionLogo;
                }

                if ($country && !$competition->country) {
                    $updates['country'] = $country;
                }

                if ($countryFlag && !$competition->country_flag) {
                    $updates['country_flag'] = $countryFlag;
                }
                if ($competitionType && $competition->competition_type !== $competitionType) {
                    $updates['competition_type'] = $competitionType;
                }

                if (!empty($updates)) {
                    $competition->update($updates);
                }

                return $competition;
            }
        }

        return Competition::create([
            'name' => $name,
            'country' => $country,
            'country_flag' => $countryFlag,
            'competition_type' => $competitionType ?? null,
            'logo' => $competitionLogo,
            'is_active' => true,
        ]);
    }

    /**
     * الموافقة على المباراة.
     */
    public function approve(
        PendingMatch $pendingMatch,
        ApiFootballService $apiFootball
    ) {
        if ($pendingMatch->review_status !== 'pending') {
            return back()->with(
                'error',
                'هذه المباراة تمت مراجعتها من قبل.'
            );
        }

        // نستعمل نتيجة المطابقة المحفوظة وقت الاستيراد لتفادي طلب API مكرر.
        $apiCompetition = $pendingMatch->raw_data['api_competition'] ?? [];

        $apiFixtureId = !empty($apiCompetition['fixture_id'])
            ? (int) $apiCompetition['fixture_id']
            : $this->findApiFixtureId($pendingMatch, $apiFootball);

        DB::transaction(function () use (
            $pendingMatch,
            $apiFixtureId,
            $apiCompetition
        ) {

            $competition = null;

            if ($pendingMatch->competition_name) {
                // Prefer the canonical competition identity resolved by API-Football.
                // The source page can still contain an Arabic/variant label.
                $canonicalCompetitionName = $apiCompetition['name']
                    ?? $pendingMatch->competition_name;
                $canonicalCompetitionLogo = $apiCompetition['logo']
                    ?? $pendingMatch->competition_logo;

                $competition = $this->findOrCreateCompetition(
                    $canonicalCompetitionName,
                    $canonicalCompetitionLogo,
                    $apiCompetition['country'] ?? $pendingMatch->country,
                    $apiCompetition['flag'] ?? $pendingMatch->country_flag,
                    $apiCompetition['competition_type'] ?? $pendingMatch->competition_type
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

            // Reuse an API-Football-imported match when the same fixture
            // was already added by the automatic daily importer.
            $match = $apiFixtureId
                ? MatchGame::where('api_fixture_id', $apiFixtureId)->first()
                : null;

            if (!$match) {
                $match = MatchGame::where('external_id', $pendingMatch->external_id)->first();
            }

            if (!$match) {
                $match = MatchGame::create([
                    'external_id' => $pendingMatch->external_id,
                    'competition_id' => $competition?->id,
                    'home_team_id' => $homeTeam->id,
                    'away_team_id' => $awayTeam->id,
                    'starts_at' => $pendingMatch->starts_at,
                    'status' => 'scheduled',
                    'api_fixture_id' => $apiFixtureId,
                ]);
            } else {
                $matchUpdates = [];

                if (!$match->api_fixture_id && $apiFixtureId) {
                    $matchUpdates['api_fixture_id'] = $apiFixtureId;
                }

                // A previously imported fixture may be linked to a stale/wrong
                // competition. Correct the relation during approval.
                if ($competition && (int) $match->competition_id !== (int) $competition->id) {
                    $matchUpdates['competition_id'] = $competition->id;
                }

                if (!empty($matchUpdates)) {
                    $match->update($matchUpdates);
                }
            }

            $pendingMatch->update([
                'review_status' => 'approved',
                'match_game_id' => $match->id,
                'approved_at' => now(),
            ]);
        });

        if ($apiFixtureId) {
            $message = 'تمت الموافقة وربط المباراة بنجاح مع API-Football.';
        } else {
            $message = 'تمت الموافقة على المباراة، ولكن لم يتم العثور على تطابق مؤكد في API-Football.';
        }

        return redirect()
            ->route('admin.pending-matches.index')
            ->with('success', $message);
    }

    /**
     * رفض المباراة.
     */
    public function reject(PendingMatch $pendingMatch)
    {
        if ($pendingMatch->review_status !== 'pending') {
            return back()->with(
                'error',
                'هذه المباراة تمت مراجعتها من قبل.'
            );
        }

        $pendingMatch->update([
            'review_status' => 'rejected',
        ]);

        return redirect()
            ->route('admin.pending-matches.index')
            ->with('success', 'تم رفض المباراة.');
    }
}
