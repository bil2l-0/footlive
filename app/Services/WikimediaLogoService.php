<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use DOMDocument;
use DOMElement;
use Throwable;

class WikimediaLogoService
{
    private string $apiUrl = 'https://commons.wikimedia.org/w/api.php';

    private string $userAgent = 'FootLiveBot/1.0 (https://footlive.ethiodeploy.app)';

    private array $ignoredWords = [
        'fc', 'cf', 'sc', 'afc', 'club', 'football',
        'team', 'the', 'of', 'de', 'da', 'la', 'le',
        'logo', 'official', 'footballclub',
    ];

    private array $excludedTerms = [
        '120 years',
        'anniversary',
        'commemorative',
        'celebration',
        'variant',
        'negative',
        'white',
        'flag',
        'pictogram',
        'wordmark',
        'museum',
        'campaign',
        'next gen',
        'women',
        'woman',
        'academy',
        'youth',
        'futsal',
        'esports',
        'tv logo',
        'old logo',
    ];

    public function downloadLogo(string $name, string $type = 'teams'): ?array
    {
        if (!in_array($type, ['teams', 'competitions'], true)) {
            throw new \InvalidArgumentException('Invalid logo type.');
        }

        $name = trim($name);

        if ($name === '') {
            return null;
        }

        try {
            $response = Http::timeout(30)
                ->withUserAgent($this->userAgent)
                ->get($this->apiUrl, [
                    'action' => 'query',
                    'format' => 'json',
                    'generator' => 'search',
                    'gsrsearch' => $name . ' logo',
                    'gsrnamespace' => 6,
                    'gsrlimit' => 30,
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|mime|extmetadata',
                ]);

            if (!$response->successful()) {
                return null;
            }

            $pages = $response->json('query.pages', []);

            if (!is_array($pages) || empty($pages)) {
                return null;
            }

            $candidates = [];

            foreach ($pages as $page) {
                $title = $page['title'] ?? '';
                $info = $page['imageinfo'][0] ?? [];

                $mime = $info['mime'] ?? '';
                $url = $info['url'] ?? '';
                $metadata = $info['extmetadata'] ?? [];

                if ($mime !== 'image/svg+xml') {
                    continue;
                }

                if (!$this->titleMatches($name, $title)) {
                    continue;
                }

                if ($this->isExcludedTitle($title)) {
                    continue;
                }

                if (!filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }

                $license = $this->metadataValue(
                    $metadata,
                    'LicenseShortName'
                );

                if (!$license) {
                    continue;
                }

                $candidates[] = [
                    'title' => $title,
                    'url' => $url,
                    'metadata' => $metadata,
                    'license' => $license,
                    'score' => $this->scoreTitle($title),
                ];
            }

            if (empty($candidates)) {
                return null;
            }

            usort($candidates, function ($a, $b) {
                return $b['score'] <=> $a['score'];
            });

            foreach ($candidates as $candidate) {
                $imageResponse = Http::timeout(30)
                    ->withUserAgent($this->userAgent)
                    ->get($candidate['url']);

                if (!$imageResponse->successful()) {
                    continue;
                }

                $svg = $imageResponse->body();

                if (!$this->isSafeTransparentSvg($svg)) {
                    continue;
                }

                $slug = Str::slug($name) ?: 'logo';

                $hash = substr(
                    hash('sha256', $name . '|' . $candidate['title']),
                    0,
                    12
                );

                $filePath = $type . '/' . $slug . '-' . $hash . '.svg';

                $licensePath = $filePath . '.license.json';

                $saved = Storage::disk('public')->put(
                    $filePath,
                    $svg
                );

                if (!$saved) {
                    return null;
                }

                $commonsPage = 'https://commons.wikimedia.org/wiki/'
                    . rawurlencode(
                        str_replace(' ', '_', $candidate['title'])
                    );

                $licenseData = [
                    'name' => $name,
                    'file_title' => $candidate['title'],
                    'source_url' => $candidate['url'],
                    'commons_page' => $commonsPage,
                    'mime' => 'image/svg+xml',
                    'license' => $candidate['license'],
                    'license_url' => $this->metadataValue(
                        $candidate['metadata'],
                        'LicenseUrl'
                    ),
                    'artist' => $this->metadataValue(
                        $candidate['metadata'],
                        'Artist'
                    ),
                    'credit' => $this->metadataValue(
                        $candidate['metadata'],
                        'Credit'
                    ),
                    'description' => $this->metadataValue(
                        $candidate['metadata'],
                        'ImageDescription'
                    ),
                    'downloaded_at' => now()->toIso8601String(),
                ];

                Storage::disk('public')->put(
                    $licensePath,
                    json_encode(
                        $licenseData,
                        JSON_PRETTY_PRINT
                        | JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                    )
                );

                return [
                    'name' => $name,
                    'file_title' => $candidate['title'],
                    'logo' => 'storage/' . $filePath,
                    'path' => $filePath,
                    'license_path' => $licensePath,
                    'license' => $candidate['license'],
                    'source_url' => $candidate['url'],
                    'commons_page' => $commonsPage,
                ];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return null;
    }

    private function titleMatches(string $name, string $title): bool
    {
        $wanted = preg_split(
            '/[^a-z0-9]+/i',
            strtolower(Str::ascii($name))
        );

        $actual = strtolower(Str::ascii($title));

        $wanted = array_filter($wanted, function ($word) {
            return strlen($word) > 1
                && !in_array($word, $this->ignoredWords, true);
        });

        if (empty($wanted)) {
            return false;
        }

        foreach ($wanted as $word) {
            if (!str_contains($actual, $word)) {
                return false;
            }
        }

        return true;
    }

    private function isExcludedTitle(string $title): bool
    {
        $title = strtolower($title);

        foreach ($this->excludedTerms as $term) {
            if (str_contains($title, $term)) {
                return true;
            }
        }

        return false;
    }

    private function scoreTitle(string $title): int
    {
        $title = strtolower($title);

        $score = 0;

        if (str_contains($title, 'logo black')) {
            $score += 100;
        } elseif (str_contains($title, 'logo')) {
            $score += 50;
        }

        if (preg_match('/\b(20\d{2})\b/', $title, $matches)) {
            $score += (int) $matches[1] - 2000;
        }

        return $score;
    }

    private function metadataValue(
        array $metadata,
        string $key
    ): ?string {
        $value = $metadata[$key]['value'] ?? null;

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim(
            html_entity_decode(
                strip_tags($value),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            )
        );
    }

    private function isSafeTransparentSvg(string $svg): bool
    {
        if ($svg === '' || strlen($svg) > 2 * 1024 * 1024) {
            return false;
        }

        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg)) {
            return false;
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument();

            $loaded = $dom->loadXML(
                $svg,
                LIBXML_NONET | LIBXML_NOBLANKS
            );

            if (!$loaded || !$dom->documentElement) {
                return false;
            }

            $root = $dom->documentElement;

            if (strtolower($root->localName) !== 'svg') {
                return false;
            }

            $forbiddenTags = [
                'script',
                'foreignObject',
                'iframe',
                'image',
                'audio',
                'video',
            ];

            $elements = $dom->getElementsByTagName('*');

            foreach ($elements as $element) {
                if (in_array(
                    strtolower($element->localName),
                    $forbiddenTags,
                    true
                )) {
                    return false;
                }

                if (!$element instanceof DOMElement) {
                    continue;
                }

                foreach ($element->attributes as $attribute) {
                    $attrName = strtolower($attribute->name);
                    $value = trim($attribute->value);

                    if (str_starts_with($attrName, 'on')) {
                        return false;
                    }

                    if (
                        in_array($attrName, ['href', 'xlink:href'], true)
                        && $value !== ''
                        && !str_starts_with($value, '#')
                    ) {
                        return false;
                    }

                    if (
                        str_contains(strtolower($value), 'javascript:')
                        || preg_match(
                            '/url\s*\(\s*["\']?\s*https?:/i',
                            $value
                        )
                    ) {
                        return false;
                    }

                    if (
                        $attrName === 'style'
                        && preg_match(
                            '/background(?:-color)?\s*:/i',
                            $value
                        )
                    ) {
                        return false;
                    }
                }
            }

            foreach ($dom->getElementsByTagName('style') as $style) {
                if (
                    preg_match(
                        '/background(?:-color)?\s*:/i',
                        $style->textContent
                    )
                ) {
                    return false;
                }
            }

            $viewBox = preg_split(
                '/[\s,]+/',
                trim($root->getAttribute('viewBox'))
            );

            if (count($viewBox) === 4) {
                $canvasWidth = (float) $viewBox[2];
                $canvasHeight = (float) $viewBox[3];

                foreach ($dom->getElementsByTagName('rect') as $rect) {
                    $x = (float) ($rect->getAttribute('x') ?: 0);
                    $y = (float) ($rect->getAttribute('y') ?: 0);

                    $width = $rect->getAttribute('width');
                    $height = $rect->getAttribute('height');

                    $fullWidth = $width === '100%'
                        || (
                            is_numeric($width)
                            && abs((float) $width - $canvasWidth) < 0.01
                        );

                    $fullHeight = $height === '100%'
                        || (
                            is_numeric($height)
                            && abs((float) $height - $canvasHeight) < 0.01
                        );

                    if (
                        abs($x) < 0.01
                        && abs($y) < 0.01
                        && $fullWidth
                        && $fullHeight
                    ) {
                        return false;
                    }
                }
            }

            return true;
        } catch (Throwable $e) {
            return false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }
}

