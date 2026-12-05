<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GooglePlaceResolverService
{
    /**
     * Allowed Google hostnames for safe redirect resolution (SSRF protection).
     *
     * @var array<int, string>
     */
    private const ALLOWED_HOSTS = [
        'maps.app.goo.gl',
        'goo.gl',
        'g.page',
        'google.com',
        'www.google.com',
        'maps.google.com',
        'search.google.com',
        'google.co.id',
        'www.google.co.id',
        'maps.google.co.id',
    ];

    /**
     * Resolve user input (Google Maps share link, g.page review link, raw Place ID, or search query).
     *
     * @return array{
     *     mode: 'resolved'|'suggestions',
     *     place_id?: string|null,
     *     review_url?: string|null,
     *     business_name?: string|null,
     *     address?: string|null,
     *     phone?: string|null,
     *     source?: string,
     *     suggestions?: array<int, array<string, mixed>>
     * }
     */
    public function resolve(string $rawInput): array
    {
        $input = trim($rawInput);

        if ($input === '') {
            throw new RuntimeException('Masukkan link Google Maps atau nama usaha Anda.');
        }

        // 1. Direct raw Google Place ID (e.g., ChIJ..., GhIJ..., EhI...)
        if (preg_match('/^(ChIJ|GhIJ|EhI|EjI)[A-Za-z0-9_-]{12,}$/', $input)) {
            return [
                'mode' => 'resolved',
                'place_id' => $input,
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($input),
                'business_name' => null,
                'address' => null,
                'source' => 'direct_place_id',
            ];
        }

        // 2. URL input (maps.app.goo.gl, google.com/maps/place/..., g.page/r/.../review, writereview)
        if ($this->looksLikeUrl($input)) {
            return $this->resolveFromUrl($input);
        }

        // 3. Business name search via Google Places API (if configured)
        $placesApiKey = trim((string) config('services.google_places.api_key', ''));
        if ($placesApiKey !== '') {
            $suggestions = $this->searchGooglePlaces($input, $placesApiKey);
            if ($suggestions !== []) {
                return [
                    'mode' => 'suggestions',
                    'suggestions' => $suggestions,
                    'source' => 'google_places_api',
                ];
            }
        }

        throw new RuntimeException(
            'Untuk deteksi instan tanpa API Key, silakan buka Google Maps → cari usaha Anda → klik "Bagikan" → tempel link-nya di sini.'
        );
    }

    /**
     * Resolve a Google Maps / g.page URL into an official Place ID & review URL.
     *
     * @return array<string, mixed>
     */
    protected function resolveFromUrl(string $url): array
    {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            $url = 'https://'.$url;
        }

        $parsed = parse_url($url);
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($host === '' || ! $this->isAllowedGoogleHost($host)) {
            throw new RuntimeException('Gunakan link resmi dari Google Maps (maps.app.goo.gl, google.com/maps, atau g.page).');
        }

        // 2a. Already a direct writereview URL with ?placeid=...
        if (preg_match('/[?&]placeid=([A-Za-z0-9_-]{12,})/i', $url, $m)) {
            return [
                'mode' => 'resolved',
                'place_id' => $m[1],
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($m[1]),
                'business_name' => null,
                'address' => null,
                'source' => 'writereview_url',
            ];
        }

        // 2b. Already a direct g.page/r/.../review link
        if ($host === 'g.page' && str_contains(strtolower($url), '/review')) {
            return [
                'mode' => 'resolved',
                'place_id' => null,
                'review_url' => $url,
                'business_name' => null,
                'address' => null,
                'source' => 'gpage_review',
            ];
        }

        // 2c. Try extracting directly from the pasted URL before making any HTTP call
        $directExtracted = $this->extractFromUrlString($url);
        if ($directExtracted !== null) {
            return $directExtracted;
        }

        // 2d. Follow redirects safely (e.g. https://maps.app.goo.gl/xxxx -> https://www.google.com/maps/place/...)
        $currentUrl = $url;
        $lastBody = '';

        for ($hop = 0; $hop < 6; $hop++) {
            $hopHost = strtolower((string) (parse_url($currentUrl, PHP_URL_HOST) ?? ''));
            if (! $this->isAllowedGoogleHost($hopHost)) {
                break;
            }

            try {
                $response = Http::timeout(10)
                    ->withoutRedirecting()
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                        'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8',
                    ])
                    ->get($currentUrl);
            } catch (\Throwable) {
                break;
            }

            $location = $response->header('Location');
            if ($response->status() >= 300 && $response->status() < 400 && is_string($location) && $location !== '') {
                if (str_starts_with($location, '/')) {
                    $scheme = (string) (parse_url($currentUrl, PHP_URL_SCHEME) ?: 'https');
                    $location = $scheme.'://'.$hopHost.$location;
                }

                $currentUrl = $location;

                // Handle Google consent redirect `?continue=...`
                $query = parse_url($currentUrl, PHP_URL_QUERY);
                if (is_string($query)) {
                    parse_str($query, $qs);
                    if (! empty($qs['continue']) && is_string($qs['continue'])) {
                        $extractedContinue = $this->extractFromUrlString($qs['continue']);
                        if ($extractedContinue !== null) {
                            return $extractedContinue;
                        }
                    }
                }

                $extracted = $this->extractFromUrlString($currentUrl);
                if ($extracted !== null) {
                    return $extracted;
                }

                continue;
            }

            $lastBody = (string) $response->body();
            break;
        }

        // 2e. Check final URL and fetched HTML body for ChIJ or 0xHEX1:0xHEX2 feature ID
        $extractedFinal = $this->extractFromUrlString($currentUrl);
        if ($extractedFinal !== null) {
            return $extractedFinal;
        }

        if ($lastBody !== '') {
            $extractedHtml = $this->extractFromHtmlBody($lastBody, $currentUrl);
            if ($extractedHtml !== null) {
                return $extractedHtml;
            }
        }

        // 2f. If Google Places API key is configured and we got a business name from the URL, resolve via Places API
        $nameGuess = $this->extractBusinessNameFromMapsUrl($currentUrl);
        $placesApiKey = trim((string) config('services.google_places.api_key', ''));
        if ($nameGuess && $placesApiKey !== '') {
            $suggestions = $this->searchGooglePlaces($nameGuess, $placesApiKey);
            if (count($suggestions) === 1) {
                $first = $suggestions[0];

                return [
                    'mode' => 'resolved',
                    'place_id' => $first['place_id'],
                    'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($first['place_id']),
                    'business_name' => $first['name'],
                    'address' => $first['address'],
                    'source' => 'google_places_api',
                ];
            }
            if ($suggestions !== []) {
                return [
                    'mode' => 'suggestions',
                    'suggestions' => $suggestions,
                    'source' => 'google_places_api',
                ];
            }
        }

        throw new RuntimeException(
            'Link Google Maps ini belum berisi titik lokasi usaha spesifik. Pastikan Anda klik dulu nama usaha Anda di Google Maps, lalu tekan "Bagikan" → "Salin Link".'
        );
    }

    /**
     * Extract Place ID from a full Google Maps URL using either explicit ChIJ or deterministic 0xHEX1:0xHEX2 encoding.
     *
     * @return array<string, mixed>|null
     */
    protected function extractFromUrlString(string $url): ?array
    {
        $decodedUrl = urldecode($url);
        $businessName = $this->extractBusinessNameFromMapsUrl($url);

        // Check explicit ChIJ... inside URL
        if (preg_match('/(ChIJ[A-Za-z0-9_-]{15,40})/', $decodedUrl, $m)) {
            return [
                'mode' => 'resolved',
                'place_id' => $m[1],
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($m[1]),
                'business_name' => $businessName,
                'address' => null,
                'source' => 'maps_url_chij',
            ];
        }

        // Check feature ID hex pair: !1s0xHEX1:0xHEX2 or ftid=0xHEX1:0xHEX2
        if (preg_match('/(?:!1s|ftid=)(0x[0-9a-fA-F]{1,16}):(0x[0-9a-fA-F]{1,16})/', $decodedUrl, $m)) {
            $placeId = $this->encodeFeatureIdToPlaceId($m[1], $m[2]);

            return [
                'mode' => 'resolved',
                'place_id' => $placeId,
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($placeId),
                'business_name' => $businessName,
                'address' => null,
                'source' => 'maps_url_ftid',
            ];
        }

        return null;
    }

    /**
     * Extract Place ID or Feature ID from Google Maps HTML response.
     *
     * @return array<string, mixed>|null
     */
    protected function extractFromHtmlBody(string $html, string $finalUrl): ?array
    {
        $businessName = $this->extractBusinessNameFromMapsUrl($finalUrl);

        if (! $businessName && preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $tm)) {
            $title = html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $title = preg_replace('/\s*·.*$/u', '', $title);
            $title = preg_replace('/\s*-\s*Google Maps.*$/iu', '', (string) $title);
            $title = trim((string) $title);
            if ($title !== '' && strtolower($title) !== 'google maps') {
                $businessName = $title;
            }
        }

        if (preg_match('/(ChIJ[A-Za-z0-9_-]{18,35})/', $html, $m)) {
            return [
                'mode' => 'resolved',
                'place_id' => $m[1],
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($m[1]),
                'business_name' => $businessName,
                'address' => null,
                'source' => 'maps_html_chij',
            ];
        }

        if (preg_match('/(0x[0-9a-fA-F]{8,16}):(0x[0-9a-fA-F]{8,16})/', $html, $m)) {
            $placeId = $this->encodeFeatureIdToPlaceId($m[1], $m[2]);

            return [
                'mode' => 'resolved',
                'place_id' => $placeId,
                'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode($placeId),
                'business_name' => $businessName,
                'address' => null,
                'source' => 'maps_html_ftid',
            ];
        }

        return null;
    }

    /**
     * Deterministically encode Google Maps feature ID (0xHEX1:0xHEX2) into official Google Place ID (ChIJ...).
     * Exact byte-level little-endian uint64 conversion — zero float precision loss on all 64-bit unsigned ints.
     */
    public function encodeFeatureIdToPlaceId(string $hex1, string $hex2): string
    {
        $clean1 = str_pad(ltrim(strtolower($hex1), '0x'), 16, '0', STR_PAD_LEFT);
        $clean2 = str_pad(ltrim(strtolower($hex2), '0x'), 16, '0', STR_PAD_LEFT);

        $bytes1 = strrev((string) hex2bin($clean1));
        $bytes2 = strrev((string) hex2bin($clean2));

        $protobuf = "\x0a\x12\x09".$bytes1."\x11".$bytes2;

        return rtrim(strtr(base64_encode($protobuf), '+/', '-_'), '=');
    }

    /**
     * Extract clean business name from `/maps/place/{Name}/...` URL path.
     */
    protected function extractBusinessNameFromMapsUrl(string $url): ?string
    {
        if (preg_match('#/maps/place/([^/@?]+)#i', $url, $m)) {
            $name = trim(urldecode(str_replace('+', ' ', $m[1])));
            if ($name !== '' && ! preg_match('/^-?\d+\.\d+/', $name)) {
                return mb_substr($name, 0, 120);
            }
        }

        $query = parse_url($url, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $qs);
            if (! empty($qs['q']) && is_string($qs['q'])) {
                $candidate = trim($qs['q']);
                if ($candidate !== '' && ! preg_match('/^-?\d+\.\d+/', $candidate)) {
                    return mb_substr($candidate, 0, 120);
                }
            }
        }

        return null;
    }

    /**
     * Optional Google Places API (New / Legacy) text search when GOOGLE_PLACES_API_KEY is configured.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function searchGooglePlaces(string $query, string $apiKey): array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.nationalPhoneNumber',
                ])
                ->post('https://places.googleapis.com/v1/places:searchText', [
                    'textQuery' => $query,
                    'languageCode' => 'id',
                    'maxResultCount' => 5,
                ]);

            if ($response->successful()) {
                $places = (array) data_get($response->json(), 'places', []);

                return collect($places)
                    ->filter(fn ($p) => ! empty($p['id']))
                    ->map(fn ($p) => [
                        'place_id' => (string) $p['id'],
                        'name' => (string) data_get($p, 'displayName.text', ''),
                        'address' => (string) ($p['formattedAddress'] ?? ''),
                        'phone' => (string) ($p['nationalPhoneNumber'] ?? ''),
                        'review_url' => 'https://search.google.com/local/writereview?placeid='.urlencode((string) $p['id']),
                    ])
                    ->values()
                    ->all();
            }
        } catch (\Throwable) {
            // Fall through silently
        }

        return [];
    }

    protected function looksLikeUrl(string $input): bool
    {
        return (bool) preg_match('#^(https?://|maps\.app\.goo\.gl/|goo\.gl/|g\.page/|www\.google\.|google\.com/maps|maps\.google\.)#i', $input);
    }

    protected function isAllowedGoogleHost(string $host): bool
    {
        return in_array($host, self::ALLOWED_HOSTS, true);
    }
}
