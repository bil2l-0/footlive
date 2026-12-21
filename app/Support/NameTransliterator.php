<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NameTransliterator
{
    public static function toEnglish(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '' || !preg_match('/\p{Arabic}/u', $name)) {
            return $name !== '' ? $name : null;
        }

        $cacheKey = 'footlive_name_en_v1_' . sha1($name);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && trim($cached) !== '') {
            return $cached;
        }

        $apiKey = trim((string) config('services.google_translate.key', ''));
        if ($apiKey !== '') {
            try {
                $response = Http::connectTimeout(2)->timeout(5)->asForm()->post(
                    'https://translation.googleapis.com/language/translate/v2',
                    [
                        'q' => $name,
                        'source' => 'ar',
                        'target' => 'en',
                        'format' => 'text',
                        'key' => $apiKey,
                    ]
                );

                $translated = $response->successful()
                    ? trim(html_entity_decode((string) $response->json('data.translations.0.translatedText', ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                    : '';

                if ($translated !== '' && preg_match('/\p{Latin}/u', $translated)) {
                    Cache::forever($cacheKey, $translated);
                    return $translated;
                }

                Log::notice('Google name translation returned no usable result', [
                    'status' => $response->status(),
                ]);
            } catch (\Throwable $exception) {
                Log::notice('Google name translation request failed', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        // ICU transliteration is a last resort only; never cache this approximation.
        if (class_exists(\Transliterator::class)) {
            $transliterator = \Transliterator::create('Arabic-Latin; Latin-ASCII; Title');
            if ($transliterator) {
                $fallback = trim((string) $transliterator->transliterate($name));
                if ($fallback !== '') {
                    return $fallback;
                }
            }
        }

        return $name;
    }
}
