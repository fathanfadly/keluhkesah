<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\GoogleReview;
use App\Models\ReviewInsight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleReviewsAndInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function createBusiness(User $owner, array $overrides = []): Business
    {
        return $owner->businesses()->create(array_merge([
            'name' => 'Kopi Nusantara',
            'slug' => 'kopi-nusantara-'.uniqid(),
            'category' => 'Cafe & Restoran',
            'google_place_id' => 'ChIJTestPlace123',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'direct',
            'is_active' => true,
        ], $overrides));
    }

    public function test_reviews_page_renders_for_owner(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        $this->actingAs($owner)
            ->get(route('reviews.index', ['business' => $business->id]))
            ->assertStatus(200);
    }

    public function test_google_places_sync_fetches_and_deduplicates_reviews_and_updates_dashboard(): void
    {
        config()->set('services.google_reviews.google_places_key', 'fake-places-key');
        config()->set('services.google_reviews.serpapi_key', null);
        config()->set('services.ai_insights.gemini_key', null);
        config()->set('services.ai_insights.openai_key', null);

        Http::fake([
            'https://places.googleapis.com/v1/places/*' => Http::response([
                'id' => 'ChIJTestPlace123',
                'rating' => 4.4,
                'userRatingCount' => 128,
                'reviews' => [
                    [
                        'name' => 'places/ChIJTestPlace123/reviews/rev-1',
                        'rating' => 2,
                        'originalText' => ['text' => 'Antrean kasir terlalu lama dan parkir mobil sempit banget.'],
                        'relativePublishTimeDescription' => '2 hari lalu',
                        'publishTime' => '2026-11-28T10:00:00Z',
                        'authorAttribution' => ['displayName' => 'Budi Santoso'],
                    ],
                    [
                        'name' => 'places/ChIJTestPlace123/reviews/rev-2',
                        'rating' => 5,
                        'text' => ['text' => 'Kopi enak dan tempatnya estetik banget buat kerja!'],
                        'relativePublishTimeDescription' => '3 hari lalu',
                        'publishTime' => '2026-11-27T10:00:00Z',
                        'authorAttribution' => ['displayName' => 'Rina Putri'],
                    ],
                ],
            ], 200),
        ]);

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        // First sync
        $this->actingAs($owner)
            ->post(route('businesses.reviews.sync', $business), [
                'provider' => 'google_places',
                'auto_analyze' => true,
            ])
            ->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertEquals(4.4, $business->google_rating);
        $this->assertSame(128, $business->google_reviews_total);
        $this->assertSame('google_places', $business->google_sync_provider);
        $this->assertDatabaseCount('google_reviews', 2);
        $this->assertDatabaseCount('review_insights', 1);

        /** @var ReviewInsight $insight */
        $insight = $business->latestReviewInsight()->firstOrFail();
        $this->assertSame('local', $insight->engine);
        $this->assertSame(2, $insight->analyzed_reviews_count);
        $this->assertSame(1, $insight->complaint_reviews_count);
        $this->assertNotEmpty($insight->top_complaints);

        // Re-syncing identical reviews must NOT duplicate rows
        $this->actingAs($owner)
            ->post(route('businesses.reviews.sync', $business), [
                'provider' => 'google_places',
                'auto_analyze' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('google_reviews', 2);

        // Dashboard loads cleanly with Google rating & insight
        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertStatus(200);
    }

    public function test_serpapi_sync_supports_pagination_and_owner_replies(): void
    {
        config()->set('services.google_reviews.serpapi_key', 'fake-serpapi-key');
        config()->set('services.google_reviews.serpapi_max_pages', 2);

        Http::fake([
            'https://serpapi.com/search.json*' => Http::sequence()
                ->push([
                    'place_info' => ['rating' => 4.2, 'reviews' => 350],
                    'reviews' => [
                        [
                            'review_id' => 'serp-1',
                            'user' => ['name' => 'Agus'],
                            'rating' => 2,
                            'snippet' => 'AC ruangan panas dan pelayanan agak lambat.',
                            'date' => 'seminggu lalu',
                            'iso_date' => '2026-11-23T08:00:00Z',
                            'response' => ['snippet' => 'Mohon maaf atas ketidaknyamanannya, segera kami perbaiki AC-nya.'],
                        ],
                    ],
                    'serpapi_pagination' => ['next_page_token' => 'page-2-token'],
                ], 200)
                ->push([
                    'reviews' => [
                        [
                            'review_id' => 'serp-2',
                            'user' => ['name' => 'Dewi'],
                            'rating' => 5,
                            'snippet' => 'Rasa mantap dan ramah sekali!',
                            'date' => '2 minggu lalu',
                            'iso_date' => '2026-11-16T08:00:00Z',
                        ],
                    ],
                ], 200),
        ]);

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        $this->actingAs($owner)
            ->post(route('businesses.reviews.sync', $business), [
                'provider' => 'serpapi',
                'auto_analyze' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertEquals(4.2, $business->google_rating);
        $this->assertSame(350, $business->google_reviews_total);
        $this->assertSame('serpapi', $business->google_sync_provider);
        $this->assertDatabaseCount('google_reviews', 2);
        $this->assertDatabaseHas('google_reviews', [
            'business_id' => $business->id,
            'external_id' => 'serp-1',
            'owner_reply' => 'Mohon maaf atas ketidaknyamanannya, segera kami perbaiki AC-nya.',
        ]);
    }

    public function test_ai_gemini_summary_and_graceful_fallback_to_local(): void
    {
        config()->set('services.ai_insights.gemini_key', 'fake-gemini-key');
        config()->set('services.ai_insights.gemini_model', 'gemini-2.5-flash');

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        $business->googleReviews()->create([
            'external_id' => 'rev-gemini-1',
            'source' => 'manual',
            'author_name' => 'Dian',
            'rating' => 2,
            'comment' => 'Parkir sangat sempit dan antrean lama di jam makan siang.',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'executive_summary' => 'Keluhan utama pelanggan berpusat pada parkir sempit dan waktu tunggu lama.',
                                    'top_complaints' => [[
                                        'topic' => 'Parkir & Antrean',
                                        'severity' => 'tinggi',
                                        'count' => 1,
                                        'summary' => 'Pelanggan mengeluhkan parkir mobil terbatas dan antrean makan siang.',
                                        'sample_quotes' => ['Parkir sangat sempit dan antrean lama di jam makan siang.'],
                                    ]],
                                    'strengths' => [],
                                    'action_recommendations' => [[
                                        'priority' => 'segera',
                                        'title' => 'Atur alur antrean jam makan siang',
                                        'detail' => 'Tambahkan staf kasir sementara saat jam 12.00-13.30.',
                                    ]],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push(['error' => ['message' => 'Quota exceeded']], 429),
        ]);

        // 1. Successful Gemini analysis
        $this->actingAs($owner)
            ->post(route('businesses.reviews.analyze', $business), ['engine' => 'gemini'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $firstInsight = $business->reviewInsights()->latest('id')->firstOrFail();
        $this->assertSame('gemini', $firstInsight->engine);
        $this->assertStringContainsString('parkir sempit', $firstInsight->executive_summary);

        // 2. When Gemini fails (429), falls back automatically to local analyzer
        $this->actingAs($owner)
            ->post(route('businesses.reviews.analyze', $business), ['engine' => 'gemini'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fallbackInsight = $business->reviewInsights()->latest('id')->firstOrFail();
        $this->assertSame('local', $fallbackInsight->engine);
        $this->assertNotEmpty($fallbackInsight->top_complaints);
    }

    public function test_manual_bulk_import_rejects_sample_mode_and_enforces_authorization(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $business = $this->createBusiness($owner);

        // Foreign user cannot import
        $this->actingAs($intruder)
            ->post(route('businesses.reviews.import', $business), [
                'mode' => 'single',
                'author_name' => 'Intruder',
                'rating' => 1,
                'comment' => 'Tidak diizinkan',
            ])
            ->assertForbidden();

        // Sample fake review mode is permanently removed (rejected by validation)
        $this->actingAs($owner)
            ->post(route('businesses.reviews.import', $business), ['mode' => 'sample'])
            ->assertSessionHasErrors('mode');

        $this->assertSame(0, $business->googleReviews()->count());

        // Owner imports single review & automatically generates insight
        $this->actingAs($owner)
            ->post(route('businesses.reviews.import', $business), [
                'mode' => 'single',
                'author_name' => 'Raka Pratama',
                'rating' => 2,
                'comment' => 'Pelayanan agak lama di jam makan siang.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, $business->googleReviews()->count());
        $this->assertDatabaseCount('review_insights', 1);

        // Owner bulk imports pipe-delimited lines
        $this->actingAs($owner)
            ->post(route('businesses.reviews.import', $business), [
                'mode' => 'bulk',
                'bulk_text' => "1 | Toni | Harga kemahalan dan porsi kecil\n5 | Maya | Pelayanan ramah dan cepat!",
                'google_rating' => 4.5,
                'google_reviews_total' => 95,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, $business->googleReviews()->count());
        $this->assertEquals(4.5, $business->fresh()->google_rating);
        $this->assertSame(95, $business->fresh()->google_reviews_total);

        // Owner can delete a review
        /** @var GoogleReview $review */
        $review = $business->googleReviews()->firstOrFail();
        $this->actingAs($owner)
            ->delete(route('businesses.reviews.destroy', [$business, $review]))
            ->assertRedirect();

        $this->assertSame(2, $business->googleReviews()->count());
    }

    public function test_artisan_sync_command_runs_successfully(): void
    {
        config()->set('services.google_reviews.google_places_key', 'fake-places-key');
        config()->set('services.google_reviews.serpapi_key', null);

        Http::fake([
            'https://places.googleapis.com/v1/places/*' => Http::response([
                'rating' => 4.7,
                'userRatingCount' => 42,
                'reviews' => [
                    [
                        'name' => 'places/cmd/reviews/1',
                        'rating' => 3,
                        'text' => ['text' => 'Toilet kurang bersih.'],
                        'authorAttribution' => ['displayName' => 'Hadi'],
                    ],
                ],
            ], 200),
        ]);

        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        $this->artisan('reviews:sync-google', [
            '--business' => $business->id,
            '--analyze' => true,
        ])->assertExitCode(0);

        $this->assertEquals(4.7, $business->fresh()->google_rating);
        $this->assertDatabaseCount('google_reviews', 1);
        $this->assertDatabaseCount('review_insights', 1);
    }
}
