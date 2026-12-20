<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class KoraForService
{
    public function fetchGame(int $gameId): array
    {
        if ($gameId <= 0) {
            throw new RuntimeException('Invalid KoraFor game ID.');
        }

        $response = Http::acceptJson()
            ->connectTimeout(8)
            ->timeout(20)
            ->retry(2, 1000)
            ->get('https://api.korafor.live/game/' . $gameId);

        if (!$response->successful()) {
            throw new RuntimeException('KoraFor HTTP ' . $response->status());
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new RuntimeException('KoraFor returned invalid JSON.');
        }

        $game = data_get($payload, 'game');
        if (!is_array($game) || (int) ($game['id'] ?? 0) !== $gameId) {
            throw new RuntimeException('KoraFor game ID did not match the requested ID.');
        }

        return $payload;
    }

    public function fetchStatistics(int $gameId): array
    {
        if ($gameId <= 0) {
            throw new RuntimeException('Invalid KoraFor game ID for statistics.');
        }

        $response = Http::acceptJson()
            ->connectTimeout(8)
            ->timeout(20)
            ->retry(2, 1000)
            ->get('https://api.korafor.live/stats/' . $gameId);

        if (!$response->successful()) {
            throw new RuntimeException('KoraFor statistics HTTP ' . $response->status());
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new RuntimeException('KoraFor returned invalid statistics JSON.');
        }

        return $payload;
    }

    public function gameIdFromSirTvUrl(?string $url): ?int
    {
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) return null;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!preg_match('/(^|\.)(sirtv\.info|siiir\.online|sirtv\.top)$/i', $host)) return null;

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $id = filter_var($query['match'] ?? $query['m'] ?? null, FILTER_VALIDATE_INT);
        return $id && $id > 0 ? (int) $id : null;
    }
}
