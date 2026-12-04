<?php

namespace App\Services;

use App\Models\Business;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleBusinessProfileService
{
    public const OAUTH_AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const OAUTH_REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    public const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public const ACCOUNTS_API_BASE = 'https://mybusinessaccountmanagement.googleapis.com/v1';

    public const BUSINESS_INFO_API_BASE = 'https://mybusinessbusinessinformation.googleapis.com/v1';

    public const REVIEWS_API_BASE = 'https://mybusiness.googleapis.com/v4';

    public const OAUTH_SCOPES = [
        'https://www.googleapis.com/auth/business.manage',
        'email',
        'profile',
    ];

    protected const STAR_RATING_MAP = [
        'ONE' => 1,
        'TWO' => 2,
        'THREE' => 3,
        'FOUR' => 4,
        'FIVE' => 5,
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.google_business.client_id'))
            && filled(config('services.google_business.client_secret'));
    }

    public function redirectUri(): string
    {
        $configured = trim((string) config('services.google_business.redirect_uri'));

        return $configured !== '' ? $configured : route('google-business.callback');
    }

    public function buildAuthorizationUrl(string $state): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException(
                'GOOGLE_OAUTH_CLIENT_ID dan GOOGLE_OAUTH_CLIENT_SECRET belum diisi di file .env.'
            );
        }

        $query = http_build_query([
            'client_id' => config('services.google_business.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::OAUTH_SCOPES),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return self::OAUTH_AUTHORIZE_URL.'?'.$query;
    }

    /**
     * Exchange OAuth authorization code for access_token & refresh_token.
     *
     * @return array{access_token: string, refresh_token: string|null, expires_in: int}
     */
    public function exchangeAuthorizationCode(string $code): array
    {
        /** @var Response $response */
        $response = Http::asForm()
            ->timeout(20)
            ->post(self::OAUTH_TOKEN_URL, [
                'code' => $code,
                'client_id' => config('services.google_business.client_id'),
                'client_secret' => config('services.google_business.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

        if (! $response->successful()) {
            $err = data_get($response->json(), 'error_description')
                ?: data_get($response->json(), 'error')
                ?: "HTTP {$response->status()}";
            throw new RuntimeException("Gagal menukar kode OAuth Google: {$err}");
        }

        $data = $response->json() ?? [];
        $accessToken = (string) ($data['access_token'] ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Google OAuth tidak mengembalikan access token.');
        }

        return [
            'access_token' => $accessToken,
            'refresh_token' => isset($data['refresh_token']) ? (string) $data['refresh_token'] : null,
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
        ];
    }

    /**
     * Fetch the Gmail address of the connected Google account.
     */
    public function fetchUserEmail(string $accessToken): ?string
    {
        try {
            /** @var Response $response */
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get(self::USERINFO_URL);

            if ($response->successful()) {
                $email = data_get($response->json(), 'email');

                return is_string($email) && $email !== '' ? $email : null;
            }
        } catch (Throwable) {
            // Non-fatal: email display is optional
        }

        return null;
    }

    /**
     * Refresh the OAuth access token for a connected business.
     */
    public function refreshAccessToken(Business $business): string
    {
        $refreshToken = (string) $business->google_oauth_refresh_token;
        if ($refreshToken === '') {
            throw new RuntimeException(
                'Sesi Google Bisnis sudah berakhir. Silakan klik "Hubungkan Google Bisnis" kembali.'
            );
        }

        /** @var Response $response */
        $response = Http::asForm()
            ->timeout(20)
            ->post(self::OAUTH_TOKEN_URL, [
                'refresh_token' => $refreshToken,
                'client_id' => config('services.google_business.client_id'),
                'client_secret' => config('services.google_business.client_secret'),
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            $err = data_get($response->json(), 'error_description')
                ?: data_get($response->json(), 'error')
                ?: "HTTP {$response->status()}";
            throw new RuntimeException("Gagal memperbarui token Google Bisnis: {$err}");
        }

        $data = $response->json() ?? [];
        $accessToken = (string) ($data['access_token'] ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Google tidak mengembalikan access token baru.');
        }

        $updates = [
            'google_oauth_access_token' => $accessToken,
            'google_oauth_expires_at' => now()->addSeconds(max(60, (int) ($data['expires_in'] ?? 3600))),
        ];

        if (! empty($data['refresh_token'])) {
            $updates['google_oauth_refresh_token'] = (string) $data['refresh_token'];
        }

        $business->forceFill($updates)->save();

        return $accessToken;
    }

    /**
     * Return a valid OAuth access token, refreshing automatically when expired or near expiry.
     */
    public function getValidAccessToken(Business $business): string
    {
        $accessToken = (string) $business->google_oauth_access_token;
        $expiresAt = $business->google_oauth_expires_at;

        if ($accessToken !== '' && $expiresAt && $expiresAt->isAfter(now()->addSeconds(120))) {
            return $accessToken;
        }

        return $this->refreshAccessToken($business);
    }

    /**
     * Fetch all Google Business Profile accounts & locations managed by the connected Google account.
     *
     * @return array<int, array{
     *     account_name: string,
     *     account_display_name: string,
     *     location_name: string,
     *     title: string,
     *     address: string|null,
     *     place_id: string|null,
     *     new_review_uri: string|null
     * }>
     */
    public function fetchAccountsAndLocations(string $accessToken): array
    {
        /** @var Response $accountsResponse */
        $accountsResponse = Http::withToken($accessToken)
            ->timeout(20)
            ->get(self::ACCOUNTS_API_BASE.'/accounts');

        if (! $accountsResponse->successful()) {
            $err = data_get($accountsResponse->json(), 'error.message') ?: "HTTP {$accountsResponse->status()}";
            throw new RuntimeException("Gagal membaca akun Google Business Profile: {$err}");
        }

        $accounts = $accountsResponse->json('accounts') ?? [];
        $results = [];

        foreach ($accounts as $account) {
            $accountName = (string) ($account['name'] ?? '');
            if ($accountName === '') {
                continue;
            }
            $accountDisplayName = (string) ($account['accountName'] ?? $accountName);

            /** @var Response $locationsResponse */
            $locationsResponse = Http::withToken($accessToken)
                ->timeout(20)
                ->get(self::BUSINESS_INFO_API_BASE.'/'.$accountName.'/locations', [
                    'readMask' => 'name,title,storefrontAddress,metadata',
                    'pageSize' => 100,
                ]);

            if (! $locationsResponse->successful()) {
                continue;
            }

            $locations = $locationsResponse->json('locations') ?? [];
            foreach ($locations as $loc) {
                $locationName = (string) ($loc['name'] ?? '');
                if ($locationName === '') {
                    continue;
                }

                $addressLines = data_get($loc, 'storefrontAddress.addressLines', []);
                $locality = data_get($loc, 'storefrontAddress.locality');
                $addressParts = array_filter([
                    is_array($addressLines) ? implode(', ', $addressLines) : null,
                    is_string($locality) ? $locality : null,
                ]);

                $results[] = [
                    'account_name' => $accountName,
                    'account_display_name' => $accountDisplayName,
                    'location_name' => $locationName,
                    'title' => (string) ($loc['title'] ?? 'Lokasi Tanpa Nama'),
                    'address' => ! empty($addressParts) ? implode(', ', $addressParts) : null,
                    'place_id' => data_get($loc, 'metadata.placeId'),
                    'new_review_uri' => data_get($loc, 'metadata.newReviewUri'),
                ];
            }
        }

        return $results;
    }

    /**
     * Fetch 100% of reviews for a connected business via Google Business Profile API v4 (Rp 0).
     *
     * @return array{rating: float|null, total_reviews: int|null, reviews: array<int, array<string, mixed>>}
     */
    public function fetchAllReviews(Business $business): array
    {
        if (! $business->isGoogleBusinessConnected()) {
            throw new RuntimeException(
                'Usaha ini belum terhubung ke Google Business Profile. Klik "Hubungkan Google Bisnis" terlebih dahulu.'
            );
        }

        $accessToken = $this->getValidAccessToken($business);
        $parentPath = $this->buildLocationParentPath(
            (string) $business->google_gbp_account_name,
            (string) $business->google_gbp_location_name,
        );

        $maxPages = max(1, min(50, (int) config('services.google_business.max_pages', 20)));
        $rating = null;
        $totalReviews = null;
        $reviews = [];
        $nextPageToken = null;

        for ($page = 1; $page <= $maxPages; $page++) {
            $query = ['pageSize' => 50];
            if ($nextPageToken) {
                $query['pageToken'] = $nextPageToken;
            }

            /** @var Response $response */
            $response = Http::withToken($accessToken)
                ->timeout(25)
                ->get(self::REVIEWS_API_BASE.'/'.$parentPath.'/reviews', $query);

            if (! $response->successful()) {
                $err = data_get($response->json(), 'error.message') ?: "HTTP {$response->status()}";
                throw new RuntimeException("Google Business Profile API gagal menarik ulasan: {$err}");
            }

            $data = $response->json() ?? [];

            if ($page === 1) {
                if (isset($data['averageRating'])) {
                    $rating = round((float) $data['averageRating'], 2);
                }
                if (isset($data['totalReviewCount'])) {
                    $totalReviews = (int) $data['totalReviewCount'];
                }
            }

            $rawReviews = is_array($data['reviews'] ?? null) ? $data['reviews'] : [];
            foreach ($rawReviews as $item) {
                $authorName = (string) (data_get($item, 'reviewer.displayName') ?: 'Pengguna Google');
                $starEnum = strtoupper((string) ($item['starRating'] ?? 'FIVE'));
                $star = self::STAR_RATING_MAP[$starEnum] ?? 5;
                $comment = trim((string) ($item['comment'] ?? ''));
                $publishedAt = $this->parseDate($item['updateTime'] ?? $item['createTime'] ?? null);

                $externalId = (string) (
                    $item['reviewId']
                    ?? $item['name']
                    ?? sha1($authorName.'|'.($item['createTime'] ?? '').'|'.$comment)
                );

                $reviews[] = [
                    'external_id' => mb_substr($externalId, 0, 191),
                    'author_name' => $authorName,
                    'author_photo_url' => data_get($item, 'reviewer.profilePhotoUrl'),
                    'rating' => $star,
                    'comment' => $comment !== '' ? $comment : null,
                    'relative_time' => $publishedAt?->diffForHumans(),
                    'published_at' => $publishedAt,
                    'owner_reply' => data_get($item, 'reviewReply.comment'),
                    'raw_payload' => $item,
                ];
            }

            $nextPageToken = $data['nextPageToken'] ?? null;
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
     * Disconnect Google Business Profile OAuth from a business and best-effort revoke token.
     */
    public function disconnect(Business $business): void
    {
        $tokenToRevoke = (string) ($business->google_oauth_refresh_token ?: $business->google_oauth_access_token);
        if ($tokenToRevoke !== '') {
            try {
                Http::asForm()->timeout(10)->post(self::OAUTH_REVOKE_URL, [
                    'token' => $tokenToRevoke,
                ]);
            } catch (Throwable) {
                // Best-effort revoke; always clear local tokens regardless
            }
        }

        $business->forceFill([
            'google_oauth_email' => null,
            'google_oauth_access_token' => null,
            'google_oauth_refresh_token' => null,
            'google_oauth_expires_at' => null,
            'google_gbp_account_name' => null,
            'google_gbp_location_name' => null,
            'google_gbp_location_title' => null,
            'google_gbp_connected_at' => null,
            'google_sync_error' => null,
        ])->save();
    }

    /**
     * Combine accountName ("accounts/123") and locationName ("locations/456" or already full path) safely.
     */
    protected function buildLocationParentPath(string $accountName, string $locationName): string
    {
        $cleanLocation = trim($locationName, '/');
        if (str_starts_with($cleanLocation, 'accounts/')) {
            return $cleanLocation;
        }

        $cleanAccount = trim($accountName, '/');

        return $cleanAccount.'/'.$cleanLocation;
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
