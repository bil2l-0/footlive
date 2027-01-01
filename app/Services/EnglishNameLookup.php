<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * English names for the stadium and referee, which KoraFor sends in Arabic.
 */
class EnglishNameLookup
{
    /** Well-known stadiums, keyed by the normalised Arabic name (see normalize()). */
    private const STADIUMS = [
        'ايلاندرود' => "Elland Road",
        'انفيلد' => "Anfield",
        'انفيلدرود' => "Anfield",
        'اولدترافورد' => "Old Trafford",
        'الامارات' => "Emirates Stadium",
        'ستامفوردبريدج' => "Stamford Bridge",
        'الاتحادللطيران' => "Etihad Stadium",
        'طيرانالاتحاد' => "Etihad Stadium",
        'توتنهامهوتسبير' => "Tottenham Hotspur Stadium",
        'توتنهامهوتسبر' => "Tottenham Hotspur Stadium",
        'فيلابارك' => "Villa Park",
        'سانتجيمسبارك' => "St James' Park",
        'سيلهرستبارك' => "Selhurst Park",
        'سلهرستبارك' => "Selhurst Park",
        'كرافنكوتيج' => "Craven Cottage",
        'كرافينكوتيج' => "Craven Cottage",
        'غوديسونبارك' => "Goodison Park",
        'جوديسونبارك' => "Goodison Park",
        'هيلديكنسون' => "Hill Dickinson Stadium",
        'فيتاليتي' => "Vitality Stadium",
        'امريكاناكسبريس' => "American Express Stadium",
        'اميكس' => "American Express Stadium",
        'جيتيككوميونيتي' => "Gtech Community Stadium",
        'برينتفوردكوميونيتي' => "Gtech Community Stadium",
        'سيتيجراوند' => "City Ground",
        'سيتيغراوند' => "City Ground",
        'النور' => "Stadium of Light",
        'بورتمانرود' => "Portman Road",
        'لندنالاولمبي' => "London Stadium",
        'ويمبلي' => "Wembley Stadium",
        'سانتياغوبرنابيو' => "Santiago Bernabéu",
        'سانتياجوبرنابيو' => "Santiago Bernabéu",
        'كامبنو' => "Camp Nou",
        'سبوتيفايكامبنو' => "Camp Nou",
        'الاولبارك' => "Al-Awwal Park",
        'المملكةارينا' => "Kingdom Arena",
    ];

    /** Latin name from the provider's URL slug, e.g. "farai-hallam" => "Farai Hallam". */
    public function fromSlug(?string $slug): ?string
    {
        $name = trim(str_replace('-', ' ', urldecode((string) $slug)));

        return preg_match('/^[\p{Latin}\s.\']+$/u', $name) ? mb_convert_case($name, MB_CASE_TITLE) : null;
    }

    public function stadium(?string $arabic): ?string
    {
        return self::STADIUMS[$this->normalize((string) $arabic)] ?? $this->fromWikipedia($arabic);
    }

    /**
     * Title of the English Wikipedia article linked from the matching Arabic one.
     * Returns null rather than guessing when the Arabic title is not close enough.
     */
    public function fromWikipedia(?string $arabic): ?string
    {
        $arabic = trim((string) $arabic);
        if ($arabic === '' || !preg_match('/\p{Arabic}/u', $arabic)) return null;

        $key = 'english_name_v1_' . sha1($arabic);
        $cached = Cache::get($key);
        if ($cached !== null) return $cached ?: null;

        $found = null;
        try {
            $response = Http::connectTimeout(2)->timeout(3)
                ->withHeaders(['User-Agent' => 'FootLive/1.0 (contact: support.footlive@gmail.com)'])
                ->get('https://ar.wikipedia.org/w/api.php', [
                    'action' => 'query',
                    'generator' => 'search',
                    'gsrsearch' => $arabic,
                    'gsrlimit' => 5,
                    'prop' => 'langlinks',
                    'lllang' => 'en',
                    'lllimit' => 5,
                    'format' => 'json',
                    'formatversion' => 2,
                ]);

            $wanted = $this->normalize($arabic);
            $best = 0;
            foreach ((array) data_get($response->json(), 'query.pages', []) as $page) {
                similar_text($wanted, $this->normalize($page['title'] ?? ''), $score);
                $english = data_get($page, 'langlinks.0.title');
                if ($english && $score >= 80 && $score > $best) {
                    $best = $score;
                    // "Anfield (stadium)" => "Anfield"
                    $found = trim(preg_replace('/\s*\([^)]*\)$/u', '', $english));
                }
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        Cache::put($key, $found ?? false, $found ? now()->addDays(30) : now()->addHour());

        return $found;
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/\([^)]*\)|^(ملعب|استاد|إستاد)\s+/u', '', trim($value));

        return preg_replace(['/[أإآ]/u', '/وو/u', '/\s+/u'], ['ا', 'و', ''], $value);
    }
}
