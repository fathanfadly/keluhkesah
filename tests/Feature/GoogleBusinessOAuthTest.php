<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleBusinessOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.google_business.client_id', 'test-client-id.apps.googleusercontent.com');
        config()->set('services.google_business.client_secret', 'test-client-secret');
        config()->set('services.google_business.redirect_uri', 'http://localhost/google-business/callback');
        config()->set('services.google_reviews.google_places_key', null);
        config()->set('services.google_reviews.serpapi_key', null);
    }

    private function createBusiness(User $owner, array $overrides = []): Business
    {
        return $owner->businesses()->create(array_merge([
            'name' => 'Usahaku Cafe',
            'slug' => 'usahaku-cafe-'.uniqid(),
            'category' => 'Cafe & Restoran',
            'google_place_id' => null,
            'google_review_url' => null,
            'brand_color' => '#0F766E',
            'redirect_mode' => 'direct',
            'is_active' => true,
        ], $overrides));
    }

    public function test_oauth_redirect_and_single_location_auto_bind_syncs_all_reviews(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        // Step 1: Redirect to Google OAuth consent screen
        $redirectResponse = $this->actingAs($owner)
            ->get(route('businesses.google-business.connect', $business));

        $redirectResponse->assertRedirect();
        $location = (string) $redirectResponse->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('business.manage', $location);
        $this->assertStringContainsString('access_type=offline', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        // Step 2: Callback exchanges code, lists 1 location, auto-binds, and fetches paginated reviews
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fake-access-token',
                'refresh_token' => '1//fake-refresh-token',
                'expires_in' => 3600,
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'email' => 'owner.cafe@gmail.com',
            ], 200),
            'https://mybusinessaccountmanagement.googleapis.com/v1/accounts' => Http::response([
                'accounts' => [
                    ['name' => 'accounts/111222', 'accountName' => 'Usahaku Group'],
                ],
            ], 200),
            'https://mybusinessbusinessinformation.googleapis.com/v1/accounts/111222/locations*' => Http::response([
                'locations' => [[
                    'name' => 'locations/999888',
                    'title' => 'Usahaku Kemang',
                    'storefrontAddress' => [
                        'addressLines' => ['Jl. Kemang Raya No. 1'],
                        'locality' => 'Jakarta Selatan',
                    ],
                    'metadata' => [
                        'placeId' => 'ChIJAutoFilledPlaceId',
                        'newReviewUri' => 'https://search.google.com/local/writereview?placeid=ChIJAutoFilledPlaceId',
                    ],
                ]],
            ], 200),
            'https://mybusiness.googleapis.com/v4/accounts/111222/locations/999888/reviews*' => Http::sequence()
                ->push([
                    'averageRating' => 4.6,
                    'totalReviewCount' => 2,
                    'reviews' => [[
                        'reviewId' => 'gbp-rev-1',
                        'reviewer' => ['displayName' => 'Andi', 'profilePhotoUrl' => 'https://example.com/a.jpg'],
                        'starRating' => 'TWO',
                        'comment' => 'Antrean kasir agak lama saat jam makan siang.',
                        'createTime' => '2026-11-28T09:00:00Z',
                        'reviewReply' => ['comment' => 'Terima kasih masukannya kak Andi!'],
                    ]],
                    'nextPageToken' => 'page-2-token',
                ], 200)
                ->push([
                    'reviews' => [[
                        'reviewId' => 'gbp-rev-2',
                        'reviewer' => ['displayName' => 'Siti'],
                        'starRating' => 'FIVE',
                        'comment' => 'Tempat nyaman dan kopi enak sekali!',
                        'createTime' => '2026-11-29T10:00:00Z',
                    ]],
                ], 200),
        ]);

        $callbackResponse = $this->actingAs($owner)
            ->get(route('google-business.callback', [
                'code' => 'fake-auth-code',
                'state' => $state,
            ]));

        $callbackResponse->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertTrue($business->isGoogleBusinessConnected());
        $this->assertSame('owner.cafe@gmail.com', $business->google_oauth_email);
        $this->assertSame('accounts/111222', $business->google_gbp_account_name);
        $this->assertSame('locations/999888', $business->google_gbp_location_name);
        $this->assertSame('Usahaku Kemang', $business->google_gbp_location_title);
        $this->assertSame('ChIJAutoFilledPlaceId', $business->google_place_id);
        $this->assertEquals(4.6, $business->google_rating);
        $this->assertSame(2, $business->google_reviews_total);
        $this->assertSame('google_business_profile', $business->google_sync_provider);

        // Tokens must NEVER leak into serialized arrays/JSON
        $serialized = $business->toArray();
        $this->assertArrayNotHasKey('google_oauth_access_token', $serialized);
        $this->assertArrayNotHasKey('google_oauth_refresh_token', $serialized);

        // Both pages of reviews imported with proper star conversion & owner reply
        $this->assertDatabaseCount('google_reviews', 2);
        $this->assertDatabaseHas('google_reviews', [
            'business_id' => $business->id,
            'external_id' => 'gbp-rev-1',
            'source' => 'google_business_profile',
            'rating' => 2,
            'owner_reply' => 'Terima kasih masukannya kak Andi!',
        ]);
        $this->assertDatabaseHas('google_reviews', [
            'business_id' => $business->id,
            'external_id' => 'gbp-rev-2',
            'rating' => 5,
        ]);
    }

    public function test_multi_location_account_shows_picker_and_binds_selected_branch(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        // Seed state via connect endpoint
        $redirectResponse = $this->actingAs($owner)
            ->get(route('businesses.google-business.connect', $business));
        parse_str((string) parse_url((string) $redirectResponse->headers->get('Location'), PHP_URL_QUERY), $params);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.multi-access',
                'refresh_token' => '1//multi-refresh',
                'expires_in' => 3600,
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['email' => 'cabang@gmail.com'], 200),
            'https://mybusinessaccountmanagement.googleapis.com/v1/accounts' => Http::response([
                'accounts' => [['name' => 'accounts/555', 'accountName' => 'Chain']],
            ], 200),
            'https://mybusinessbusinessinformation.googleapis.com/v1/accounts/555/locations*' => Http::response([
                'locations' => [
                    ['name' => 'locations/1', 'title' => 'Cabang Jakarta', 'metadata' => ['placeId' => 'ChIJ_JKT']],
                    ['name' => 'locations/2', 'title' => 'Cabang Bandung', 'metadata' => ['placeId' => 'ChIJ_BDG']],
                ],
            ], 200),
            'https://mybusiness.googleapis.com/v4/accounts/555/locations/2/reviews*' => Http::response([
                'averageRating' => 4.9,
                'totalReviewCount' => 1,
                'reviews' => [[
                    'reviewId' => 'bdg-1',
                    'reviewer' => ['displayName' => 'Dedi'],
                    'starRating' => 'FIVE',
                    'comment' => 'Cabang Bandung mantap!',
                ]],
            ], 200),
        ]);

        // Callback stores both locations in session instead of guessing
        $this->actingAs($owner)
            ->get(route('google-business.callback', [
                'code' => 'multi-code',
                'state' => $params['state'],
            ]))
            ->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas("gbp_pending_locations.{$business->id}");

        $this->assertFalse($business->fresh()->isGoogleBusinessConnected());

        // Owner selects Cabang Bandung
        $this->actingAs($owner)
            ->post(route('businesses.google-business.location', $business), [
                'account_name' => 'accounts/555',
                'location_name' => 'locations/2',
            ])
            ->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertTrue($business->isGoogleBusinessConnected());
        $this->assertSame('Cabang Bandung', $business->google_gbp_location_title);
        $this->assertSame('ChIJ_BDG', $business->google_place_id);
        $this->assertEquals(4.9, $business->google_rating);
        $this->assertDatabaseHas('google_reviews', ['external_id' => 'bdg-1']);
    }

    public function test_expired_access_token_auto_refreshes_on_sync_and_disconnect_clears_tokens(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusiness($owner, [
            'google_oauth_email' => 'toko@gmail.com',
            'google_oauth_access_token' => 'expired-token',
            'google_oauth_refresh_token' => '1//valid-refresh',
            'google_oauth_expires_at' => now()->subMinutes(10),
            'google_gbp_account_name' => 'accounts/777',
            'google_gbp_location_name' => 'locations/888',
            'google_gbp_location_title' => 'Toko Jaya',
            'google_gbp_connected_at' => now()->subDay(),
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fresh-access-token',
                'expires_in' => 3600,
            ], 200),
            'https://mybusiness.googleapis.com/v4/accounts/777/locations/888/reviews*' => Http::response([
                'averageRating' => 4.8,
                'totalReviewCount' => 15,
                'reviews' => [[
                    'reviewId' => 'refreshed-1',
                    'reviewer' => ['displayName' => 'Lina'],
                    'starRating' => 'FOUR',
                    'comment' => 'Pelayanan oke!',
                ]],
            ], 200),
            'https://oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        // Auto sync should pick google_business_profile (Rp 0) and refresh expired token automatically
        $this->actingAs($owner)
            ->post(route('businesses.reviews.sync', $business), [
                'provider' => 'auto',
                'auto_analyze' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertSame('ya29.fresh-access-token', $business->google_oauth_access_token);
        $this->assertEquals(4.8, $business->google_rating);
        $this->assertDatabaseHas('google_reviews', ['external_id' => 'refreshed-1', 'rating' => 4]);

        // Disconnect clears everything
        $this->actingAs($owner)
            ->delete(route('businesses.google-business.disconnect', $business))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($business->fresh()->isGoogleBusinessConnected());
        $this->assertNull($business->fresh()->google_oauth_refresh_token);
    }

    public function test_invalid_oauth_state_is_rejected(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)
            ->get(route('google-business.callback', [
                'code' => 'some-code',
                'state' => 'tampered-state',
            ]))
            ->assertRedirect(route('reviews.index'))
            ->assertSessionHas('error');
    }
}
