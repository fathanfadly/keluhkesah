<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Services\CustomerProvisioningService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminBusinessController extends Controller
{
    public function index(Request $request, CustomerProvisioningService $provisioning): Response
    {
        $channelFilter = (string) $request->query('channel', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));

        $realBusinessesBase = Business::query()->whereHas('user', fn ($q) => $q->where('is_demo', false));

        $stats = [
            'total_customers' => (int) User::query()->where('role', User::ROLE_CUSTOMER)->where('is_demo', false)->count(),
            'total_businesses' => (int) (clone $realBusinessesBase)->count(),
            'active_businesses' => (int) (clone $realBusinessesBase)
                ->where('is_active', true)
                ->where('payment_status', Business::PAYMENT_PAID)
                ->count(),
            'unpaid_businesses' => (int) (clone $realBusinessesBase)
                ->where(function ($q) {
                    $q->where('is_active', false)
                        ->orWhere('payment_status', '!=', Business::PAYMENT_PAID);
                })
                ->count(),
            'door_to_door_businesses' => (int) (clone $realBusinessesBase)
                ->where('acquisition_channel', Business::CHANNEL_DOOR_TO_DOOR)
                ->count(),
            'marketplace_businesses' => (int) (clone $realBusinessesBase)
                ->where('acquisition_channel', Business::CHANNEL_MARKETPLACE)
                ->count(),
            'web_businesses' => (int) (clone $realBusinessesBase)
                ->where('acquisition_channel', Business::CHANNEL_WEB_SELF_SERVICE)
                ->count(),
        ];

        $businesses = (clone $realBusinessesBase)
            ->with(['user', 'activeQrCard'])
            ->withCount(['reviewFeedbacks', 'googleReviews'])
            ->when($channelFilter !== 'all', fn ($q) => $q->where('acquisition_channel', $channelFilter))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true)->where('payment_status', Business::PAYMENT_PAID))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where(function ($sub) {
                $sub->where('is_active', false)->orWhere('payment_status', '!=', Business::PAYMENT_PAID);
            }))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.strtolower($search).'%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(category) LIKE ?', [$like])
                        ->orWhereHas('user', fn ($uq) => $uq
                            ->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like]))
                        ->orWhereHas('activeQrCard', fn ($cq) => $cq->whereRaw('LOWER(code) LIKE ?', [$like]));
                });
            })
            ->latest()
            ->limit(150)
            ->get()
            ->map(function (Business $b) use ($provisioning) {
                $owner = $b->user;
                $card = $b->activeQrCard;
                $scanUrl = $card ? $card->scan_url : $b->public_review_url;
                $claimUrl = ($owner && ! $owner->isStaff()) ? $owner->claimAccountUrl() : null;

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'slug' => $b->slug,
                    'category' => $b->category,
                    'brand_color' => $b->brand_color,
                    'acquisition_channel' => $b->acquisition_channel,
                    'is_active' => $b->is_active,
                    'is_unlocked' => $b->isUnlocked(),
                    'payment_status' => $b->payment_status ?: Business::PAYMENT_PAID,
                    'scans_count' => (int) $b->scans_count,
                    'google_clicks_count' => (int) $b->google_clicks_count,
                    'google_rating' => $b->google_rating,
                    'total_reviews' => (int) $b->google_reviews_count + (int) $b->review_feedbacks_count,
                    'smart_qr_code' => $card?->code,
                    'scan_url' => $scanUrl,
                    'customer_id' => $owner?->id,
                    'customer_name' => $owner?->name,
                    'customer_email' => $owner?->email,
                    'customer_phone' => $owner?->phone ?: $b->phone,
                    'customer_claimed' => $owner ? (! $owner->hasPendingClaim()) : true,
                    'claim_url' => $claimUrl,
                    'whatsapp_url' => ($owner && $scanUrl !== '') ? $provisioning->buildWhatsAppHandoffUrl(
                        phone: (string) ($owner->phone ?: $b->phone),
                        customerName: $owner->name,
                        businessName: $b->name,
                        scanUrl: $scanUrl,
                        claimUrl: $claimUrl,
                    ) : null,
                    'created_at' => $b->created_at?->translatedFormat('d M Y'),
                    'created_at_human' => $b->created_at?->diffForHumans(),
                ];
            });

        return Inertia::render('Admin/Businesses', [
            'stats' => $stats,
            'businesses' => $businesses,
            'filters' => [
                'channel' => $channelFilter,
                'status' => $statusFilter,
                'q' => $search,
            ],
        ]);
    }
}
