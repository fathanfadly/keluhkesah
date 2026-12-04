<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Order;
use App\Models\QrCard;
use App\Models\QrScan;
use App\Models\User;
use App\Services\CustomerProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesDashboardController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $paidOrdersQuery = Order::query()->where('status', Order::STATUS_PAID);

        $totalCustomers = (int) User::query()->where('role', User::ROLE_CUSTOMER)->count();
        $claimedCustomers = (int) User::query()
            ->where('role', User::ROLE_CUSTOMER)
            ->whereNull('claim_token')
            ->count();

        $totalBusinesses = (int) Business::query()->count();
        $activeBusinesses = (int) Business::query()
            ->where('is_active', true)
            ->where('payment_status', Business::PAYMENT_PAID)
            ->count();

        $stats = [
            'total_customers' => $totalCustomers,
            'claimed_customers' => $claimedCustomers,
            'unclaimed_customers' => max(0, $totalCustomers - $claimedCustomers),
            'total_businesses' => $totalBusinesses,
            'active_businesses' => $activeBusinesses,
            'unpaid_businesses' => max(0, $totalBusinesses - $activeBusinesses),
            'total_scans' => (int) QrScan::query()->count(),
            'total_revenue' => (int) (clone $paidOrdersQuery)->sum('amount'),
            'total_paid_orders' => (int) (clone $paidOrdersQuery)->count(),
            'door_to_door_count' => (int) Business::query()->where('acquisition_channel', Business::CHANNEL_DOOR_TO_DOOR)->count(),
            'door_to_door_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_DOOR_TO_DOOR)->sum('amount'),
            'marketplace_count' => (int) Business::query()->where('acquisition_channel', Business::CHANNEL_MARKETPLACE)->count(),
            'marketplace_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_MARKETPLACE)->sum('amount'),
            'web_count' => (int) Business::query()->where('acquisition_channel', Business::CHANNEL_WEB_SELF_SERVICE)->count(),
            'web_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_WEB_SELF_SERVICE)->sum('amount'),
            'waiting_verification_count' => (int) Order::query()->where('status', Order::STATUS_WAITING_VERIFICATION)->count(),
            'unclaimed_qr_count' => (int) QrCard::query()->where('status', QrCard::STATUS_UNCLAIMED)->count(),
            'active_qr_count' => (int) QrCard::query()->where('status', QrCard::STATUS_ACTIVE)->count(),
            'total_qr_count' => (int) QrCard::query()->count(),
        ];

        $pendingVerifications = Order::query()
            ->with(['user', 'business'])
            ->where('status', Order::STATUS_WAITING_VERIFICATION)
            ->where('channel', Order::CHANNEL_WEB_SELF_SERVICE)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'status' => $o->status,
                'amount' => $o->amount,
                'payment_proof_note' => $o->payment_proof_note,
                'customer_name' => $o->user?->name,
                'customer_email' => $o->user?->email,
                'business_id' => $o->business_id,
                'business_name' => $o->business?->name,
                'created_at_human' => $o->created_at?->diffForHumans(),
            ]);

        $recentBusinesses = Business::query()
            ->with(['user', 'activeQrCard'])
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (Business $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'category' => $b->category,
                'brand_color' => $b->brand_color,
                'acquisition_channel' => $b->acquisition_channel,
                'is_active' => $b->is_active,
                'is_unlocked' => $b->isUnlocked(),
                'scans_count' => (int) $b->scans_count,
                'smart_qr_code' => $b->activeQrCard?->code,
                'customer_name' => $b->user?->name,
                'customer_phone' => $b->user?->phone ?: $b->phone,
                'created_at_human' => $b->created_at?->diffForHumans(),
            ]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'pendingVerifications' => $pendingVerifications,
            'recentBusinesses' => $recentBusinesses,
            'handoffSummary' => $request->session()->get('marketplace_handoff'),
        ]);
    }

    public function index(Request $request, CustomerProvisioningService $provisioning): Response
    {
        $channelFilter = (string) $request->query('channel', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));

        $paidOrdersQuery = Order::query()->where('status', Order::STATUS_PAID);

        $stats = [
            'total_revenue' => (int) (clone $paidOrdersQuery)->sum('amount'),
            'total_paid_orders' => (int) (clone $paidOrdersQuery)->count(),
            'door_to_door_count' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_DOOR_TO_DOOR)->count(),
            'door_to_door_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_DOOR_TO_DOOR)->sum('amount'),
            'marketplace_count' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_MARKETPLACE)->count(),
            'marketplace_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_MARKETPLACE)->sum('amount'),
            'web_count' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_WEB_SELF_SERVICE)->count(),
            'web_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_WEB_SELF_SERVICE)->sum('amount'),
            'waiting_verification_count' => (int) Order::query()->where('status', Order::STATUS_WAITING_VERIFICATION)->count(),
            'unclaimed_qr_count' => (int) QrCard::query()->where('status', QrCard::STATUS_UNCLAIMED)->count(),
            'active_qr_count' => (int) QrCard::query()->where('status', QrCard::STATUS_ACTIVE)->count(),
        ];

        $pendingVerifications = Order::query()
            ->with(['user', 'business'])
            ->whereIn('status', [Order::STATUS_WAITING_VERIFICATION, Order::STATUS_PENDING])
            ->where('channel', Order::CHANNEL_WEB_SELF_SERVICE)
            ->orderByRaw("CASE WHEN status = 'waiting_verification' THEN 0 ELSE 1 END")
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'status' => $o->status,
                'amount' => $o->amount,
                'plan_code' => $o->plan_code,
                'payment_method' => $o->payment_method,
                'payment_proof_note' => $o->payment_proof_note,
                'customer_name' => $o->user?->name,
                'customer_email' => $o->user?->email,
                'business_id' => $o->business_id,
                'business_name' => $o->business?->name,
                'created_at_human' => $o->created_at?->diffForHumans(),
            ]);

        $orders = Order::query()
            ->with(['user', 'business.activeQrCard', 'qrCard'])
            ->when($channelFilter !== 'all', fn ($q) => $q->where('channel', $channelFilter))
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.strtolower($search).'%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(order_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(external_ref, \'\')) LIKE ?', [$like])
                        ->orWhereHas('business', fn ($bq) => $bq->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('user', fn ($uq) => $uq->whereRaw('LOWER(name) LIKE ? OR LOWER(email) LIKE ?', [$like, $like]));
                });
            })
            ->latest()
            ->limit(60)
            ->get()
            ->map(function (Order $o) use ($provisioning) {
                $owner = $o->user;
                $biz = $o->business;
                $card = $o->qrCard ?: $biz?->activeQrCard;
                $scanUrl = $card ? $card->scan_url : ($biz?->public_review_url ?: '');
                $claimUrl = $owner?->claimAccountUrl();

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'channel' => $o->channel,
                    'marketplace_platform' => $o->marketplace_platform,
                    'plan_code' => $o->plan_code,
                    'amount' => $o->amount,
                    'status' => $o->status,
                    'payment_method' => $o->payment_method,
                    'external_ref' => $o->external_ref,
                    'payment_proof_note' => $o->payment_proof_note,
                    'customer_id' => $owner?->id,
                    'customer_name' => $owner?->name,
                    'customer_email' => $owner?->email,
                    'customer_phone' => $owner?->phone,
                    'business_id' => $biz?->id,
                    'business_name' => $biz?->name,
                    'qr_code' => $card?->code,
                    'scan_url' => $scanUrl,
                    'claim_url' => $claimUrl,
                    'whatsapp_url' => ($owner && $biz && $scanUrl !== '') ? $provisioning->buildWhatsAppHandoffUrl(
                        phone: (string) ($owner->phone ?: $biz->phone),
                        customerName: $owner->name,
                        businessName: $biz->name,
                        scanUrl: $scanUrl,
                        claimUrl: $claimUrl,
                    ) : null,
                    'created_at' => $o->created_at?->translatedFormat('d M Y H:i'),
                ];
            });

        return Inertia::render('Admin/Index', [
            'stats' => $stats,
            'pendingVerifications' => $pendingVerifications,
            'orders' => $orders,
            'filters' => [
                'channel' => $channelFilter,
                'status' => $statusFilter,
                'q' => $search,
            ],
            'handoffSummary' => $request->session()->get('marketplace_handoff'),
        ]);
    }

    public function approveOrder(Request $request, Order $order): RedirectResponse
    {
        $order->markAsPaid(
            paymentMethod: $order->payment_method ?: 'manual_verified',
            externalRef: 'ADMIN-'.$request->user()->id.'-'.now()->timestamp,
        );

        return back()->with(
            'success',
            "Pembayaran {$order->order_number} disetujui! QR Code untuk \"{$order->business?->name}\" sekarang AKTIF."
        );
    }

    public function rejectOrder(Order $order): RedirectResponse
    {
        if ($order->status !== Order::STATUS_PAID) {
            $order->forceFill(['status' => Order::STATUS_FAILED])->save();

            if ($order->business && ! $order->business->isUnlocked()) {
                $order->business->forceFill([
                    'payment_status' => Business::PAYMENT_UNPAID,
                    'is_active' => false,
                ])->save();
            }
        }

        return back()->with('success', "Pesanan {$order->order_number} ditandai gagal / belum valid.");
    }

    public function regenerateClaimLink(User $user): RedirectResponse
    {
        if ($user->isStaff()) {
            return back()->with('error', 'Akun staff tidak memerlukan tautan klaim.');
        }

        $user->issueClaimToken(30);

        return back()->with('success', "Tautan klaim akun baru untuk {$user->name} berhasil dibuat (aktif 30 hari).");
    }
}
