<?php

namespace App\Console\Commands;

use App\Models\MatchGame;
use App\Services\KoraForService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class UpdateKoraForMatches extends Command
{
    protected $signature = 'footlive:update-korafor';
    protected $description = 'Refresh KoraFor live data and confirm full-time status for SirTV-linked matches';

    public function handle(KoraForService $koraFor): int
    {
        // Repair invalid states on every future fixture BEFORE provider identity checks.
        // Previously, an identity mismatch caused an early continue and left stale 3-0/FT
        // values in the database even though the scheduled kickoff was still in the future.
        $futureNow = now('UTC');
        $prematureFixtures = MatchGame::query()
            ->whereNotNull('starts_at')
            ->where('starts_at', '>', $futureNow)
            ->where(function ($invalid) {
                $invalid->whereIn('status', ['live', 'finished'])
                    ->orWhereNotNull('home_score')
                    ->orWhereNotNull('away_score')
                    ->orWhereNotNull('live_minute')
                    ->orWhereNotNull('ended_at')
                    ->orWhereNotNull('finished_at');
            })
            ->get();

        $repairedPrematureFixtures = 0;
        foreach ($prematureFixtures as $futureMatch) {
            $futureMatch->home_score = null;
            $futureMatch->away_score = null;
            $futureMatch->live_minute = null;
            $futureMatch->ended_at = null;
            $futureMatch->finished_at = null;
            $futureMatch->status = (
                $futureMatch->stream_url
                && $futureMatch->starts_at->lte($futureNow->copy()->addMinutes(15))
            ) ? 'starting_soon' : 'scheduled';
            $futureMatch->save();
            $repairedPrematureFixtures++;

            Log::warning('Repaired premature live/finished state before kickoff', [
                'match_id' => $futureMatch->id,
                'starts_at_utc' => $futureMatch->starts_at->copy()->utc()->toIso8601String(),
                'status' => $futureMatch->status,
            ]);
        }

        if ($repairedPrematureFixtures > 0) {
            $this->warn("Repaired {$repairedPrematureFixtures} future fixtures with premature scores/status.");
        }
        $query = MatchGame::query()
            ->whereNotNull('starts_at')
            // Begin pre-match lineup/statistics polling exactly ten minutes before kickoff.
            // The workflow runs every minute, so newly published team sheets are picked up
            // on the next cycle without waiting for the match to become live.
            ->where('starts_at', '<=', now()->addMinutes(10))
            ->where('starts_at', '>=', now()->subHours(48))
            // Live-data polling must not depend on a video stream URL.
            // Keep refreshing recently finished matches for six hours so KoraFor
            // can publish late final events, statistics or lineup corrections.
            ->where(function ($activeOrRecentlyFinished) {
                $activeOrRecentlyFinished->whereNull('status')
                    ->orWhere('status', '!=', 'finished')
                    ->orWhere(function ($finished) {
                        $finished->where('status', 'finished')
                            ->where('starts_at', '>=', now()->subHours(6));
                    });
            });

        // Check every recently started match with a SirTV/KoraFor link,
        // not only rows whose database status already says "live".
        $matches = $query->orderBy('starts_at')->get();

        $updated = 0;
        $skippedIdentityMismatch = 0;
        $failed = 0;
        foreach ($matches as $match) {
            $gameId = $match->korafor_match_id
                ? (int) $match->korafor_match_id
                : $koraFor->gameIdFromSirTvUrl($match->stream_url);
            if (!$gameId) {
                $this->warn("Match {$match->id}: SirTV URL has no valid match parameter.");
                continue;
            }

            try {
                $payload = $koraFor->fetchGame($gameId);
                // Match-level statistics are provided by KoraFor's separate /stats/{id} endpoint.
                // Never cache an empty pre-live response: otherwise it hides newly published
                // live statistics for 15 minutes. While live, refresh non-empty stats every minute.
                try {
                    $statsCacheKey = 'korafor_match_stats_' . $gameId;
                    $cachedStats = Cache::get($statsCacheKey);
                    if (is_array($cachedStats) && $cachedStats !== []) {
                        $payload['stats'] = $cachedStats;
                    } else {
                        $freshStats = $koraFor->fetchStatistics($gameId);
                        $payload['stats'] = $freshStats;
                        if ($freshStats !== []) {
                            Cache::put($statsCacheKey, $freshStats, now()->addMinute());
                        }
                    }
                } catch (\Throwable $statsError) {
                    Log::notice('KoraFor match statistics fetch failed', [
                        'match_id' => $match->id,
                        'korafor_match_id' => $gameId,
                        'error' => $statsError->getMessage(),
                    ]);
                    $payload['stats'] = [];
                }
                $game = $payload['game'];
                $statusText = mb_strtolower((string) data_get($game, 'statusText', ''));
                $statusShort = mb_strtolower((string) data_get($game, 'shortStatusText', ''));

                // Verify that the KoraFor ID belongs to this exact FootLive fixture.
                // SirTV can list the same teams in either home/away order; remember
                // the orientation so scores are never assigned to the wrong side.
                $sameOrder = false;
                $reversedOrder = false;

                // The SirTV linker verifies the provider fixture using both team names
                // and the kickoff window before it writes this trusted link. This avoids
                // maintaining an ever-growing list of Arabic/English club aliases.
                if ($match->korafor_link_verified_at && (int) $match->korafor_match_id === $gameId) {
                    $reversedOrder = (bool) $match->korafor_reversed;
                    $sameOrder = !$reversedOrder;
                } else {
                    $normalizeTeam = static function ($name) use ($match): string {
                        $name = mb_strtolower(trim((string) $name));
                        $tokens = preg_split('/[^\\p{L}\\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                        $tokens = array_values(array_filter($tokens, static fn ($token) => !in_array(
                            $token,
                            ['el', 'al', 'the', 'of', 'fc', 'sc', 'club', 'football', 'sports'],
                            true
                        )));
                        $normalized = implode('', $tokens);
    
                        // Provider naming variants for Saudi clubs. KoraFor/SirTV may
                        // omit "Jeddah" or use Arabic "الاتحاد" for Ittihad Jeddah.
                        // The match ID is first discovered from the exact SirTV fixture card.
                        $aliases = [
                            'انبي' => 'enppi',
                            'إنبي' => 'enppi',
                            'الزمالك' => 'zamalek',
                            'بيراميدز' => 'pyramids',
                            'البنكالاهلي' => 'nationalbankegypt',
                            'البنكالأهلي' => 'nationalbankegypt',
                            'nationalbank' => 'nationalbankegypt',
                            'nationalbankegypt' => 'nationalbankegypt',
                            'ittihad' => 'ittihadjeddah',
                            'alittihad' => 'ittihadjeddah',
                            'ittihadclub' => 'ittihadjeddah',
                            'alittihadclub' => 'ittihadjeddah',
                            'ittihadjeddah' => 'ittihadjeddah',
                            'alittihadjeddah' => 'ittihadjeddah',
                            'الاتحاد' => 'ittihadjeddah',
                            'اتحادجدة' => 'ittihadjeddah',
                            'الاتحادجدة' => 'ittihadjeddah',
                            'الاتحادالسعودي' => 'ittihadjeddah',
                            'taawoun' => 'altaawoun',
                            'altaawoun' => 'altaawoun',
                            'taawon' => 'altaawoun',
                            'altaawon' => 'altaawoun',
                            'taawun' => 'altaawoun',
                            'altaawun' => 'altaawoun',
                            'التعاون' => 'altaawoun',
                            'neom' => 'neom',
                            'نيوم' => 'neom',
                            // Saudi Riyadh clubs are returned in Arabic by KoraFor/SirTV,
                            // while FootLive stores their English names with city suffixes.
                            'nassr' => 'alnassr',
                            'nassrriyadh' => 'alnassr',
                            'alnassr' => 'alnassr',
                            'alnassrfcriyadh' => 'alnassr',
                            'النصر' => 'alnassr',
                            'النصرالرياضي' => 'alnassr',
                            'hilal' => 'alhilal',
                            'hilalriyadh' => 'alhilal',
                            'alhilal' => 'alhilal',
                            'alhilalriyadh' => 'alhilal',
                            'الهلال' => 'alhilal',
                            'الهلالالرياضي' => 'alhilal',
                            // KoraFor occasionally returns the Egyptian Petrojet label
                            // merged with "منتخب السويس". This exact provider variant
                            // is safe only as an alias for Petrojet; do not use fuzzy matching.
                            // English FootLive names versus Arabic KoraFor fixture labels.
                            'ليدزيونايتد' => 'leedsunited',
                            'ليدز' => 'leedsunited',
                            'إيفرتون' => 'everton',
                            'ايفرتون' => 'everton',
                            'منتخبالسويسبتروجت' => 'petrojet',
                            'بتروجت' => 'petrojet',
                            'petrojet' => 'petrojet',
                        ];
    
                        // The Arabic display name "الأهلي" is ambiguous across
                        // Saudi and Egyptian competitions. Resolve it from the fixture's
                        // competition instead of accepting a cross-league false match.
                        $competitionName = mb_strtolower((string) ($match->competition?->name ?? ''));
                        if (in_array($normalized, ['الأهلي', 'الاهلي'], true)) {
                            if (str_contains($competitionName, 'saudi')
                                || str_contains($competitionName, 'السعود')
                                || str_contains($competitionName, 'روشن')) {
                                return 'ahlijeddah';
                            }
                            if (str_contains($competitionName, 'egypt')
                                || str_contains($competitionName, 'مصر')
                                || str_contains($competitionName, 'المصري')) {
                                return 'ahly';
                            }
                        }
    
                        return $aliases[$normalized] ?? $normalized;
                    };
    
                    $footHome = $normalizeTeam($match->homeTeam?->name);
                    $footAway = $normalizeTeam($match->awayTeam?->name);
                    $providerHome = $normalizeTeam(data_get($game, 'homeCompetitor.name'));
                    $providerAway = $normalizeTeam(data_get($game, 'awayCompetitor.name'));
                    $sameOrder = $footHome !== '' && $footAway !== ''
                        && $providerHome !== '' && $providerAway !== ''
                        && $footHome === $providerHome && $footAway === $providerAway;
                    $reversedOrder = $footHome !== '' && $footAway !== ''
                        && $providerHome !== '' && $providerAway !== ''
                        && $footHome === $providerAway && $footAway === $providerHome;
    
                    if (!$sameOrder && !$reversedOrder) {
                        $identityDetails = [
                            'match_id' => $match->id,
                            'korafor_match_id' => $gameId,
                            'footlive_home' => $match->homeTeam?->name,
                            'footlive_away' => $match->awayTeam?->name,
                            'korafor_home' => data_get($game, 'homeCompetitor.name'),
                            'korafor_away' => data_get($game, 'awayCompetitor.name'),
                            'normalized' => [
                                'footlive_home' => $footHome,
                                'footlive_away' => $footAway,
                                'korafor_home' => $providerHome,
                                'korafor_away' => $providerAway,
                            ],
                        ];
                        Log::warning('KoraFor fixture identity mismatch; refusing to update match status or score', $identityDetails);
                        // Emit exact names into the scheduled workflow output as well, so a
                        // provider naming variant can be diagnosed without guessing from IDs.
                        $this->warn('KoraFor identity mismatch details: ' . json_encode(
                            $identityDetails,
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        ));
                        // A naming mismatch is a safe skip, not a scheduler failure.
                        // Do not write any score/status until the exact fixture identity is verified.
                        $skippedIdentityMismatch++;
                        continue;
                    }
    
    
                }

                $matchStarted = $match->starts_at
                    && $match->starts_at->getTimestamp() <= now('UTC')->getTimestamp();

                $match->korafor_match_id = $gameId;
                $match->korafor_data = $payload;
                $match->korafor_updated_at = now();

                $minute = data_get($game, 'gameTime');
                if ($matchStarted && is_numeric($minute) && (int) $minute >= 0) {
                    $match->live_minute = (int) $minute;
                }

                $venue = data_get($game, 'venue.name');
                if (is_string($venue) && trim($venue) !== '') {
                    $match->stadium = trim($venue);
                    if (!preg_match('/[\x{0600}-\x{06FF}]/u', $venue)) $match->stadium_en = trim($venue);
                }

                $referee = data_get($game, 'officials.0.name');
                if (is_string($referee) && trim($referee) !== '') {
                    $match->referee = trim($referee);
                    if (!preg_match('/[\x{0600}-\x{06FF}]/u', $referee)) $match->referee_en = trim($referee);
                }

                // Persist KoraFor lineups, statistics and events during the ten-minute
                // pre-kickoff window. Never publish scores or accept LIVE/FT provider
                // states until the scheduled start time.
                if ($matchStarted) {
                    $home = data_get($game, $reversedOrder ? 'awayCompetitor.score' : 'homeCompetitor.score');
                    $away = data_get($game, $reversedOrder ? 'homeCompetitor.score' : 'awayCompetitor.score');
                    // KoraFor uses -1 as a pre-kickoff / unavailable score sentinel.
                    if (is_numeric($home) && (int) $home >= 0) $match->home_score = (int) $home;
                    if (is_numeric($away) && (int) $away >= 0) $match->away_score = (int) $away;
                } else {
                    // Undo any premature FT/score written by an earlier bad provider response.
                    $match->home_score = null;
                    $match->away_score = null;
                    if ($match->status === 'finished' || $match->status === 'live') {
                        $match->status = (
                            $match->stream_url
                            && $match->starts_at
                            && $match->starts_at->lte(now('UTC')->addMinutes(15))
                        ) ? 'starting_soon' : 'scheduled';
                    }
                    $match->ended_at = null;
                    $match->finished_at = null;
                    $match->live_minute = null;
                }

                $statusId = (int) data_get($game, 'statusId', 0);
                $justEnded = data_get($game, 'justEnded', false);
                $isFinished = $matchStarted && ($statusId === 3
                    || str_contains($statusText, 'finished')
                    || str_contains($statusText, 'full time')
                    || str_contains($statusText, 'full-time')
                    || str_contains($statusText, 'match ended')
                    || str_contains($statusText, 'انتهت')
                    || str_contains($statusText, 'نهاية المباراة')
                    || in_array($statusShort, ['finished', 'ended', 'ft', 'aet', 'after extra time', 'after penalties', 'انتهت'], true)
                    || $justEnded === true
                    || $justEnded === 1
                    || $justEnded === '1'
                    || $justEnded === 'true');

                // A short "pen" status or explicit penalty-shootout text means play is
                // still active, not full-time. Clear any stale end marker created by
                // earlier status parsing so the match cannot expire during the shootout.
                $penaltyShootoutInProgress = $statusShort === 'pen'
                    || str_contains($statusText, 'penalty shootout')
                    || str_contains($statusText, 'ركلات الترجيح');

                if ($matchStarted && !$isFinished && $penaltyShootoutInProgress) {
                    $match->ended_at = null;
                    $match->finished_at = null;
                    $match->status = 'live';
                }

                // HARD PRE-KICKOFF GUARD (2026-12-31): provider FT/LIVE labels are not
                // authoritative before FootLive's scheduled kickoff. Keep the fixture upcoming,
                // clear any stale score/end markers, and never enter the full-time grace logic.
                if (!$matchStarted) {
                    $match->home_score = null;
                    $match->away_score = null;
                    $match->live_minute = null;
                    $match->ended_at = null;
                    $match->finished_at = null;
                    $match->status = (
                        $match->stream_url
                        && $match->starts_at
                        && $match->starts_at->lte(now('UTC')->addMinutes(15))
                    ) ? 'starting_soon' : 'scheduled';

                    Log::info('KoraFor pre-kickoff guard applied; provider status ignored', [
                        'match_id' => $match->id,
                        'korafor_match_id' => $gameId,
                        'starts_at_utc' => $match->starts_at?->copy()->utc()->toIso8601String(),
                        'provider_status_id' => data_get($game, 'statusId'),
                        'provider_status_text' => $statusText,
                        'provider_short_status' => $statusShort,
                        'stored_status' => $match->status,
                    ]);
                }

                // Botola Pro keeps its YouTube player and LIVE status for five minutes
                // after KoraFor confirms full-time. Other competitions retain the existing 3 minutes.
                $isBotolaPro = $match->competition && (
                    str_contains(mb_strtolower((string) $match->competition->name), 'botola pro')
                    || str_contains((string) $match->competition->name, 'الدوري الوطني الاحترافي')
                    || str_contains((string) $match->competition->name, 'البطولة الاحترافية')
                );
                $finishGraceMinutes = $isBotolaPro ? 5 : 3;

                if ($isFinished && !$match->ended_at) {
                    $match->ended_at = now();
                }

                $gracePeriodPassed = $match->ended_at
                    && $match->ended_at->copy()->addMinutes($finishGraceMinutes)->lte(now());

                if ($match->ended_at && $gracePeriodPassed) {
                    $match->status = 'finished';
                    // Remove the embedded player when its competition-specific grace period ends.
                    $match->stream_url = null;
                } elseif ($isFinished || $match->ended_at) {
                    $match->status = 'live';
                } elseif ($matchStarted && (
                    (is_numeric($minute) && (float) $minute > 0)
                    || str_contains($statusText, 'الشوط')
                    || str_contains($statusText, 'مباشر')
                    || str_contains($statusText, 'استراحة')
                    || str_contains($statusText, 'وقت إضافي')
                    || str_contains($statusText, 'ركلات الترجيح')
                    || in_array($statusShort, ['live', 'ht', '1h', '2h', 'et', 'pen'], true)
                )) {
                    $match->status = 'live';
                }

                $match->save();

                // Record what the primary provider actually supplied. These counts
                // make it possible to distinguish a provider-data gap from a page-rendering issue.
                $homeLineupMembers = data_get($game, 'homeCompetitor.lineups.members', []);
                $awayLineupMembers = data_get($game, 'awayCompetitor.lineups.members', []);
                $matchEvents = data_get($game, 'events', []);
                $matchStats = data_get($payload, 'stats.statistics', data_get($payload, 'statistics', []));
                $snapshot = [
                    'match_id' => $match->id,
                    'korafor_match_id' => $gameId,
                    'home' => $match->homeTeam?->name,
                    'away' => $match->awayTeam?->name,
                    'home_score' => $match->home_score,
                    'away_score' => $match->away_score,
                    'status' => $match->status,
                    'home_lineup_members' => is_countable($homeLineupMembers) ? count($homeLineupMembers) : 0,
                    'away_lineup_members' => is_countable($awayLineupMembers) ? count($awayLineupMembers) : 0,
                    'events' => is_countable($matchEvents) ? count($matchEvents) : 0,
                    'statistics_rows' => is_countable($matchStats) ? count($matchStats) : 0,
                    'updated_at' => $match->korafor_updated_at?->toIso8601String(),
                ];
                Log::info('KoraFor match data snapshot stored', $snapshot);
                $this->line(sprintf(
                    'KoraFor data: %s vs %s | score %s-%s | lineups %d/%d | events %d | statistics rows %d',
                    $snapshot['home'] ?? 'Home',
                    $snapshot['away'] ?? 'Away',
                    (string) ($snapshot['home_score'] ?? '-'),
                    (string) ($snapshot['away_score'] ?? '-'),
                    $snapshot['home_lineup_members'],
                    $snapshot['away_lineup_members'],
                    $snapshot['events'],
                    $snapshot['statistics_rows']
                ));

                $updated++;
                $this->info("KoraFor updated MatchGame #{$match->id} from game #{$gameId}.");
            } catch (\Throwable $e) {
                Log::warning('KoraFor match update failed', [
                    'match_id' => $match->id,
                    'korafor_match_id' => $gameId,
                    'error' => $e->getMessage(),
                ]);
                $failed++;
                $this->error("Match {$match->id}: {$e->getMessage()}");
            }
        }

        $this->info("KoraFor updater v2027-01-01d (Arabic Leeds/Everton aliases + Saudi aliases + 10-minute pre-match polling): repaired {$repairedPrematureFixtures} premature future fixtures; updated {$updated}/{$matches->count()} matches; identity mismatches safely skipped: {$skippedIdentityMismatch}; failed: {$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
