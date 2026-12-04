<?php

namespace App\Services;

use App\Models\Business;
use App\Models\GoogleReview;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleReviewSyncService
{
    public const PROVIDER_AUTO = 'auto';

    public const PROVIDER_GOOGLE_BUSINESS_PROFILE = 'google_business_profile';

    public const PROVIDER_GOOGLE_PLACES = 'google_places';

    public const PROVIDER_SERPAPI = 'serpapi';

    public function __construct(
        protected GoogleBusinessProfileService $gbpService,
    ) {}

    /**
     * Report which providers are configured in .env so the UI can show clear status.
     *
     * @return array{
     *     configured_default: string,
     *     google_business_oauth_configured: bool,
     *     google_business_redirect_uri: string,
     *     google_places_configured: bool,
     *     serpapi_configured: bool,
     *     recommended_provider: string|null
     * }
     */
    public function providerStatus(): array
    {
        $gbpConfigured = $this->gbpService->isConfigured();
        $googlePlacesConfigured = filled(config('services.google_reviews.google_places_key'));
        $serpApiConfigured = filled(config('services.google_reviews.serpapi_key'));
        $configuredDefault = (string) config('services.google_reviews.provider', self::PROVIDER_AUTO);

        $recommended = null;
        if ($configuredDefault === self::PROVIDER_GOOGLE_BUSINESS_PROFILE && $gbpConfigured) {
            $recommended = self::PROVIDER_GOOGLE_BUSINESS_PROFILE;
        } elseif ($configuredDefault === self::PROVIDER_SERPAPI && $serpApiConfigured) {
            $recommended = self::PROVIDER_SERPAPI;
        } elseif ($configuredDefault === self::PROVIDER_GOOGLE_PLACES && $googlePlacesConfigured) {
            $recommended = self::PROVIDER_GOOGLE_PLACES;
        } elseif ($gbpConfigured) {
            $recommended = self::PROVIDER_GOOGLE_BUSINESS_PROFILE;
        } elseif ($serpApiConfigured) {
            $recommended = self::PROVIDER_SERPAPI;
        } elseif ($googlePlacesConfigured) {
            $recommended = self::PROVIDER_GOOGLE_PLACES;
        }

        return [
            'configured_default' => $configuredDefault,
            'google_business_oauth_configured' => $gbpConfigured,
            'google_business_redirect_uri' => $this->gbpService->redirectUri(),
            'google_places_configured' => $googlePlacesConfigured,
            'serpapi_configured' => $serpApiConfigured,
            'recommended_provider' => $recommended,
        ];
    }

    /**
     * Resolve which provider to execute for a sync call.
     */
    public function resolveProvider(?string $requested = null, ?Business $business = null): string
    {
        $choice = $requested ?: (string) config('services.google_reviews.provider', self::PROVIDER_AUTO);
        $googlePlacesKey = (string) config('services.google_reviews.google_places_key');
        $serpApiKey = (string) config('services.google_reviews.serpapi_key');

        if ($choice === self::PROVIDER_GOOGLE_BUSINESS_PROFILE) {
            if (! $business || ! $business->isGoogleBusinessConnected()) {
                throw new RuntimeException(
                    'Usaha ini belum terhubung ke Google Business Profile. Klik tombol "Hubungkan Google Bisnis" terlebih dahulu.'
                );
            }

            return self::PROVIDER_GOOGLE_BUSINESS_PROFILE;
        }

        if ($choice === self::PROVIDER_GOOGLE_PLACES) {
            if ($googlePlacesKey === '') {
                throw new RuntimeException(
                    'GOOGLE_PLACES_API_KEY belum diisi di file .env. Hubungkan Google Bisnis (Gratis Rp 0) atau pilih provider SerpAPI.'
                );
            }

            return self::PROVIDER_GOOGLE_PLACES;
        }

        if ($choice === self::PROVIDER_SERPAPI) {
            if ($serpApiKey === '') {
                throw new RuntimeException(
                    'SERPAPI_API_KEY belum diisi di file .env. Hubungkan Google Bisnis (Gratis Rp 0) atau pilih provider Google Places.'
                );
            }

            return self::PROVIDER_SERPAPI;
        }

        // Auto mode: ALWAYS prioritize connected Google Business Profile OAuth (Rp 0 & 100% reviews)
        if ($business && $business->isGoogleBusinessConnected()) {
            return self::PROVIDER_GOOGLE_BUSINESS_PROFILE;
        }

        if ($serpApiKey !== '') {
            return self::PROVIDER_SERPAPI;
        }

        if ($googlePlacesKey !== '') {
            return self::PROVIDER_GOOGLE_PLACES;
        }

        throw new RuntimeException(
            'Belum ada koneksi Google Bisnis maupun API Key yang aktif. Klik "Hubungkan Google Bisnis" (Gratis Rp 0) atau isi SERPAPI_API_KEY / GOOGLE_PLACES_API_KEY di .env.'
        );
    }

    /**
     * Sync reviews and official Google rating for a business.
     *
     * @return array{
     *     provider: string,
     *     google_rating: float|null,
     *     google_reviews_total: int,
     *     fetched_count: int,
     *     created_count: int,
     *     updated_count: int
     * }
     */
    public function sync(Business $business, ?string $requestedProvider = null): array
    {
        $provider = $this->resolveProvider($requestedProvider, $business);
        $placeId = trim((string) $business->google_place_id);

        if ($provider !== self::PROVIDER_GOOGLE_BUSINESS_PROFILE && $placeId === '') {
            throw new RuntimeException(
                'Google Place ID usaha ini masih kosong. Edit profil usaha dan isi Google Place ID, atau gunakan "Hubungkan Google Bisnis".'
            );
        }

        try {
            $payload = match ($provider) {
                self::PROVIDER_GOOGLE_BUSINESS_PROFILE => $this->gbpService->fetchAllReviews($business),
                self::PROVIDER_SERPAPI => $this->fetchFromSerpApi($placeId),
                self::PROVIDER_GOOGLE_PLACES => $this->fetchFromGooglePlaces($placeId),
                default => throw new RuntimeException("Provider tidak dikenal: {$provider}"),
            };

            $counts = $this->upsertReviews($business, $payload['reviews'], $provider);

            $business->forceFill([
                'google_rating' => $payload['rating'] ?? $business->google_rating,
                'google_reviews_total' => $payload['total_reviews'] ?? max($business->google_reviews_total, $business->googleReviews()->count()),
                'google_last_synced_at' => now(),
                'google_sync_provider' => $provider,
                'google_sync_error' => null,
            ])->save();

            return [
                'provider' => $provider,
                'google_rating' => $business->google_rating,
                'google_reviews_total' => $business->google_reviews_total,
                'fetched_count' => count($payload['reviews']),
                'created_count' => $counts['created'],
                'updated_count' => $counts['updated'],
            ];
        } catch (Throwable $e) {
            $business->forceFill([
                'google_sync_error' => $e->getMessage(),
            ])->save();

            throw $e;
        }
    }

    /**
     * Fetch place rating, total reviews, and latest reviews using Google Places API (New).
     *
     * @return array{rating: float|null, total_reviews: int|null, reviews: array<int, array<string, mixed>>}
     */
    protected function fetchFromGooglePlaces(string $placeId): array
    {
        $apiKey = (string) config('services.google_reviews.google_places_key');
        $language = (string) config('services.google_reviews.language', 'id');

        /** @var Response $response */
        $response = Http::timeout(20)
            ->withHeaders([
                'X-Goog-Api-Key' => $apiKey,
                'X-Goog-FieldMask' => 'id,displayName,rating,userRatingCount,reviews',
            ])
            ->get('https://places.googleapis.com/v1/places/'.urlencode($placeId), [
                'languageCode' => $language,
            ]);

        if (! $response->successful()) {
            $errorMsg = data_get($response->json(), 'error.message') ?: "HTTP {$response->status()}";
            throw new RuntimeException("Google Places API gagal: {$errorMsg}");
        }

        $data = $response->json() ?? [];
        $rawReviews = is_array($data['reviews'] ?? null) ? $data['reviews'] : [];

        $reviews = [];
        foreach ($rawReviews as $item) {
            $authorName = (string) (data_get($item, 'authorAttribution.displayName') ?: 'Pengguna Google');
            $comment = trim((string) (data_get($item, 'originalText.text') ?? data_get($item, 'text.text') ?? ''));
            $publishTime = data_get($item, 'publishTime');
            $externalId = (string) (data_get($item, 'name') ?: sha1($authorName.'|'.$publishTime.'|'.$comment));

            $reviews[] = [
                'external_id' => mb_substr($externalId, 0, 191),
                'author_name' => $authorName,
                'author_photo_url' => data_get($item, 'authorAttribution.photoUri'),
                'rating' => max(1, min(5, (int) ($item['rating'] ?? 5))),
                'comment' => $comment !== '' ? $comment : null,
                'relative_time' => data_get($item, 'relativePublishTimeDescription'),
                'published_at' => $this->parseDate($publishTime),
                'owner_reply' => null,
                'raw_payload' => $item,
            ];
        }

        return [
            'rating' => isset($data['rating']) ? round((float) $data['rating'], 2) : null,
            'total_reviews' => isset($data['userRatingCount']) ? (int) $data['userRatingCount'] : null,
            'reviews' => $reviews,
        ];
    }

    /**
     * Fetch multiple pages of historical reviews using SerpAPI Google Maps Reviews engine.
     *
     * @return array{rating: float|null, total_reviews: int|null, reviews: array<int, array<string, mixed>>}
     */
    protected function fetchFromSerpApi(string $placeId): array
    {
        $apiKey = (string) config('services.google_reviews.serpapi_key');
        $language = (string) config('services.google_reviews.language', 'id');
        $maxPages = max(1, min(10, (int) config('services.google_reviews.serpapi_max_pages', 3)));

        $rating = null;
        $totalReviews = null;
        $reviews = [];
        $nextPageToken = null;

        for ($page = 1; $page <= $maxPages; $page++) {
            $query = [
                'engine' => 'google_maps_reviews',
                'place_id' => $placeId,
                'hl' => $language,
                'sort_by' => 'newestFirst',
                'api_key' => $apiKey,
            ];

            if ($nextPageToken) {
                $query['next_page_token'] = $nextPageToken;
            }

            /** @var Response $response */
            $response = Http::timeout(25)->get('https://serpapi.com/search.json', $query);

            if (! $response->successful()) {
                $errorMsg = data_get($response->json(), 'error') ?: "HTTP {$response->status()}";
                throw new RuntimeException("SerpAPI gagal: {$errorMsg}");
            }

            $data = $response->json() ?? [];
            if (! empty($data['error'])) {
                throw new RuntimeException('SerpAPI error: '.$data['error']);
            }

            if ($page === 1) {
                $placeRating = data_get($data, 'place_info.rating');
                $placeReviews = data_get($data, 'place_info.reviews');

                $rating = $placeRating !== null ? round((float) $placeRating, 2) : null;
                $totalReviews = $placeReviews !== null ? (int) $placeReviews : null;
            }

            $rawReviews = is_array($data['reviews'] ?? null) ? $data['reviews'] : [];
            foreach ($rawReviews as $item) {
                $authorName = (string) (data_get($item, 'user.name') ?: 'Pengguna Google');
                $comment = trim((string) (
                    data_get($item, 'extracted_snippet.original')
                    ?? data_get($item, 'snippet')
                    ?? data_get($item, 'extracted_snippet.translated')
                    ?? ''
                ));
                $isoDate = data_get($item, 'iso_date') ?? data_get($item, 'iso_date_of_last_edit');
                $externalId = (string) (data_get($item, 'review_id') ?: sha1($authorName.'|'.$isoDate.'|'.$comment));

                $reviews[] = [
                    'external_id' => mb_substr($externalId, 0, 191),
                    'author_name' => $authorName,
                    'author_photo_url' => data_get($item, 'user.thumbnail'),
                    'rating' => max(1, min(5, (int) round((float) ($item['rating'] ?? 5)))),
                    'comment' => $comment !== '' ? $comment : null,
                    'relative_time' => data_get($item, 'date'),
                    'published_at' => $this->parseDate($isoDate),
                    'owner_reply' => data_get($item, 'response.snippet'),
                    'raw_payload' => $item,
                ];
            }

            $nextPageToken = data_get($data, 'serpapi_pagination.next_page_token');
            if (! $nextPageToken) {
                break;
            }
        }

        return [
            'rating' => $rating,
            'total_reviews' => $totalReviews,
            'reviews' => $reviews,
        ];
    }

    /**
     * Import manual reviews (from form or bulk paste) into google_reviews table.
     *
     * @param  array<int, array{author_name?: string, rating: int, comment?: string|null, relative_time?: string|null, published_at?: string|null}>  $items
     * @return array{created_count: int, updated_count: int}
     */
    public function importReviews(
        Business $business,
        array $items,
        ?float $overrideRating = null,
        ?int $overrideTotal = null,
    ): array {
        $normalized = [];

        foreach ($items as $index => $item) {
            $author = trim((string) ($item['author_name'] ?? 'Pelanggan Google'));
            if ($author === '') {
                $author = 'Pelanggan Google';
            }

            $rating = max(1, min(5, (int) ($item['rating'] ?? 5)));
            $comment = isset($item['comment']) ? trim((string) $item['comment']) : null;
            $publishedAt = $this->parseDate($item['published_at'] ?? null) ?? now()->subDays($index);

            $externalId = 'manual-'.sha1(mb_strtolower($author).'|'.$rating.'|'.mb_strtolower((string) $comment));

            $normalized[] = [
                'external_id' => $externalId,
                'author_name' => $author,
                'author_photo_url' => null,
                'rating' => $rating,
                'comment' => $comment !== '' ? $comment : null,
                'relative_time' => $item['relative_time'] ?? $publishedAt->diffForHumans(),
                'published_at' => $publishedAt,
                'owner_reply' => null,
                'raw_payload' => null,
            ];
        }

        $counts = $this->upsertReviews($business, $normalized, 'manual');

        $computedAvg = $business->googleReviews()->avg('rating');
        $storedCount = $business->googleReviews()->count();

        $business->forceFill([
            'google_rating' => $overrideRating !== null
                ? round($overrideRating, 2)
                : ($computedAvg ? round((float) $computedAvg, 2) : $business->google_rating),
            'google_reviews_total' => $overrideTotal !== null
                ? max($overrideTotal, $storedCount)
                : max($business->google_reviews_total, $storedCount),
            'google_last_synced_at' => now(),
            'google_sync_provider' => $business->google_sync_provider ?: 'manual',
            'google_sync_error' => null,
        ])->save();

        return [
            'created_count' => $counts['created'],
            'updated_count' => $counts['updated'],
        ];
    }

    /**
     * Load realistic Indonesian sample Google reviews so the owner can test immediately before setting API keys.
     *
     * @return array{created_count: int, updated_count: int}
     */
    public function seedSampleReviews(Business $business): array
    {
        $samples = [
            [
                'author_name' => 'Raka Pratama',
                'rating' => 2,
                'comment' => 'Pelayanan pas jam makan siang agak lama, kemarin nunggu pesanan hampir 30 menit dan meja sebelah juga belum dibersihkan.',
                'relative_time' => '2 hari lalu',
                'published_at' => now()->subDays(2)->toIso8601String(),
            ],
            [
                'author_name' => 'Dina Marlina',
                'rating' => 3,
                'comment' => 'Produknya sebenarnya enak dan kualitasnya oke, tapi area parkir sangat sempit dan susah kalau bawa mobil saat weekend.',
                'relative_time' => '4 hari lalu',
                'published_at' => now()->subDays(4)->toIso8601String(),
            ],
            [
                'author_name' => 'Hendra Wijaya',
                'rating' => 2,
                'comment' => 'AC di bagian dalam kurang dingin, agak pengap kalau lagi ramai. Kasir juga kurang ramah saat ditanya promo.',
                'relative_time' => '6 hari lalu',
                'published_at' => now()->subDays(6)->toIso8601String(),
            ],
            [
                'author_name' => 'Salsabila Putri',
                'rating' => 1,
                'comment' => 'Antrean panjang sekali dan pesanan saya sempat salah kirim item. Semoga sistem kasir dan kecepatan staf bisa diperbaiki.',
                'relative_time' => '1 minggu lalu',
                'published_at' => now()->subDays(8)->toIso8601String(),
            ],
            [
                'author_name' => 'Bambang Kusuma',
                'rating' => 3,
                'comment' => 'Harga sedikit lebih mahal dibanding tempat sekitar, tapi kebersihan toilet masih perlu ditingkatkan.',
                'relative_time' => '1 minggu lalu',
                'published_at' => now()->subDays(10)->toIso8601String(),
            ],
            [
                'author_name' => 'Aulia Rahman',
                'rating' => 5,
                'comment' => 'Tempatnya estetik dan nyaman banget buat nongkrong. Kualitas produknya konsisten dan rasanya mantap!',
                'relative_time' => '3 hari lalu',
                'published_at' => now()->subDays(3)->toIso8601String(),
            ],
            [
                'author_name' => 'Fikri Ramadhan',
                'rating' => 5,
                'comment' => 'Recommended! Lokasinya strategis, suasana hangat, dan staf bagian depan sangat membantu.',
                'relative_time' => '5 hari lalu',
                'published_at' => now()->subDays(5)->toIso8601String(),
            ],
            [
                'author_name' => 'Novianti Sari',
                'rating' => 4,
                'comment' => 'Suka banget sama kualitasnya, cuma waktu tunggu pas ramai masih agak lama. Sisanya oke banget.',
                'relative_time' => '9 hari lalu',
                'published_at' => now()->subDays(9)->toIso8601String(),
            ],
        ];

        return $this->importReviews($business, $samples);
    }

    /**
     * Upsert normalized review rows by (business_id, external_id).
     *
     * @param  array<int, array<string, mixed>>  $reviews
     * @return array{created: int, updated: int}
     */
    protected function upsertReviews(Business $business, array $reviews, string $source): array
    {
        $created = 0;
        $updated = 0;

        foreach ($reviews as $review) {
            $existing = GoogleReview::query()
                ->where('business_id', $business->id)
                ->where('external_id', $review['external_id'])
                ->first();

            $attributes = [
                'source' => $source,
                'author_name' => $review['author_name'],
                'author_photo_url' => $review['author_photo_url'] ?? null,
                'rating' => $review['rating'],
                'comment' => $review['comment'] ?? null,
                'relative_time' => $review['relative_time'] ?? null,
                'published_at' => $review['published_at'] ?? null,
                'owner_reply' => $review['owner_reply'] ?? null,
                'raw_payload' => $review['raw_payload'] ?? null,
            ];

            if ($existing) {
                $existing->update($attributes);
                $updated++;
            } else {
                $business->googleReviews()->create(array_merge($attributes, [
                    'external_id' => $review['external_id'],
                ]));
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
