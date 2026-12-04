<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\ComplaintInsightService;
use App\Services\GoogleBusinessProfileService;
use App\Services\GoogleReviewSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class GoogleBusinessOAuthController extends Controller
{
    private const SESSION_STATE_KEY = 'google_business_oauth_state';

    public function __construct(
        protected GoogleBusinessProfileService $gbpService,
        protected GoogleReviewSyncService $syncService,
        protected ComplaintInsightService $insightService,
    ) {}

    public function redirect(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        if (! $this->gbpService->isConfigured()) {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'error',
                    'Google OAuth belum dikonfigurasi. Isi GOOGLE_OAUTH_CLIENT_ID dan GOOGLE_OAUTH_CLIENT_SECRET di file .env terlebih dahulu.'
                );
        }

        $stateToken = Str::random(40);
        $request->session()->put(self::SESSION_STATE_KEY, [
            'token' => $stateToken,
            'business_id' => $business->id,
            'user_id' => $request->user()->id,
        ]);

        return redirect()->away($this->gbpService->buildAuthorizationUrl($stateToken));
    }

    public function callback(Request $request): RedirectResponse
    {
        $savedState = $request->session()->pull(self::SESSION_STATE_KEY);
        $businessId = is_array($savedState) ? ($savedState['business_id'] ?? null) : null;

        if ($request->filled('error')) {
            $errorMsg = $request->string('error')->toString() === 'access_denied'
                ? 'Koneksi Google Bisnis dibatalkan oleh pengguna.'
                : 'Google OAuth error: '.$request->string('error')->toString();

            return redirect()
                ->route('reviews.index', $businessId ? ['business' => $businessId] : [])
                ->with('error', $errorMsg);
        }

        $incomingState = $request->string('state')->toString();
        if (
            ! is_array($savedState)
            || ! hash_equals((string) ($savedState['token'] ?? ''), $incomingState)
            || (int) ($savedState['user_id'] ?? 0) !== (int) $request->user()->id
        ) {
            return redirect()
                ->route('reviews.index')
                ->with('error', 'Sesi otorisasi Google tidak valid atau kedaluwarsa. Silakan coba klik "Hubungkan Google Bisnis" lagi.');
        }

        $business = Business::query()->findOrFail($businessId);
        Gate::authorize('update', $business);

        $code = $request->string('code')->toString();
        if ($code === '') {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('error', 'Kode otorisasi dari Google tidak ditemukan.');
        }

        try {
            $tokenData = $this->gbpService->exchangeAuthorizationCode($code);
            $email = $this->gbpService->fetchUserEmail($tokenData['access_token']);

            $updates = [
                'google_oauth_email' => $email ?: $business->google_oauth_email,
                'google_oauth_access_token' => $tokenData['access_token'],
                'google_oauth_expires_at' => now()->addSeconds(max(60, $tokenData['expires_in'])),
                'google_sync_error' => null,
            ];

            if (! empty($tokenData['refresh_token'])) {
                $updates['google_oauth_refresh_token'] = $tokenData['refresh_token'];
            }

            $business->forceFill($updates)->save();

            $locations = $this->gbpService->fetchAccountsAndLocations($tokenData['access_token']);

            if (empty($locations)) {
                return redirect()
                    ->route('reviews.index', ['business' => $business->id])
                    ->with(
                        'error',
                        'Akun Google '.($email ?: 'Anda').' berhasil login, tetapi belum memiliki lokasi usaha di Google Business Profile (atau akses API Google Business Profile belum disetujui Google).'
                    );
            }

            // Single location: bind automatically and sync immediately!
            if (count($locations) === 1) {
                return $this->bindLocationAndSync($request, $business, $locations[0]);
            }

            // Multiple locations: let owner pick which branch maps to this business
            $request->session()->put("gbp_pending_locations.{$business->id}", $locations);

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'success',
                    sprintf(
                        'Berhasil login dengan %s! Ditemukan %d lokasi Google Bisnis — pilih cabang yang sesuai di bawah.',
                        $email ?: 'Google',
                        count($locations)
                    )
                );
        } catch (Throwable $e) {
            $business->forceFill(['google_sync_error' => $e->getMessage()])->save();

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('error', $e->getMessage());
        }
    }

    public function selectLocation(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'account_name' => ['required', 'string', 'max:191'],
            'location_name' => ['required', 'string', 'max:191'],
            'title' => ['nullable', 'string', 'max:191'],
            'place_id' => ['nullable', 'string', 'max:191'],
            'new_review_uri' => ['nullable', 'string', 'max:500'],
        ]);

        // Prefer matching metadata from session pending list if present
        $pending = $request->session()->get("gbp_pending_locations.{$business->id}", []);
        $matched = collect($pending)->first(fn ($item) => ($item['account_name'] ?? '') === $validated['account_name']
            && ($item['location_name'] ?? '') === $validated['location_name']);

        $location = $matched ?: [
            'account_name' => $validated['account_name'],
            'location_name' => $validated['location_name'],
            'title' => $validated['title'] ?: $business->name,
            'place_id' => $validated['place_id'] ?? null,
            'new_review_uri' => $validated['new_review_uri'] ?? null,
        ];

        return $this->bindLocationAndSync($request, $business, $location);
    }

    public function disconnect(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $this->gbpService->disconnect($business);
        $request->session()->forget("gbp_pending_locations.{$business->id}");

        return redirect()
            ->route('reviews.index', ['business' => $business->id])
            ->with('success', 'Koneksi Google Business Profile berhasil diputuskan.');
    }

    /**
     * @param  array{account_name: string, location_name: string, title?: string|null, place_id?: string|null, new_review_uri?: string|null}  $location
     */
    protected function bindLocationAndSync(Request $request, Business $business, array $location): RedirectResponse
    {
        $updates = [
            'google_gbp_account_name' => $location['account_name'],
            'google_gbp_location_name' => $location['location_name'],
            'google_gbp_location_title' => $location['title'] ?? $business->name,
            'google_gbp_connected_at' => now(),
            'google_sync_error' => null,
        ];

        // Auto-fill Place ID & Review URL if not set yet so customer doesn't have to copy-paste!
        if (blank($business->google_place_id) && ! empty($location['place_id'])) {
            $updates['google_place_id'] = $location['place_id'];
        }
        if (blank($business->google_review_url) && ! empty($location['new_review_uri'])) {
            $updates['google_review_url'] = $location['new_review_uri'];
        }

        $business->forceFill($updates)->save();
        $request->session()->forget("gbp_pending_locations.{$business->id}");

        try {
            $result = $this->syncService->sync(
                $business->fresh(),
                GoogleReviewSyncService::PROVIDER_GOOGLE_BUSINESS_PROFILE,
            );

            if ($result['fetched_count'] > 0) {
                $this->insightService->generate($business->fresh());
            }

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'success',
                    sprintf(
                        'Google Bisnis "%s" berhasil terhubung! %d ulasan resmi ditarik (Rp 0)%s.',
                        $business->google_gbp_location_title,
                        $result['fetched_count'],
                        $result['google_rating'] ? " · Rating {$result['google_rating']}/5.0" : ''
                    )
                );
        } catch (Throwable $e) {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'error',
                    'Lokasi Google Bisnis tersambung, namun penarikan ulasan pertama gagal: '.$e->getMessage()
                );
        }
    }
}
