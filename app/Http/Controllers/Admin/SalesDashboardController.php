<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Order;
use App\Models\QrCard;
use App\Models\QrScan;
use App\Models\User;
use App\Services\CustomerProvisioningService;
use App\Services\SiteConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesDashboardController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $paidOrdersQuery = Order::query()->where('status', Order::STATUS_PAID);
        $realBusinessesBase = Business::query()->whereHas('user', fn ($q) => $q->where('is_demo', false));

        $totalCustomers = (int) User::query()->where('role', User::ROLE_CUSTOMER)->where('is_demo', false)->count();
        $claimedCustomers = (int) User::query()
            ->where('role', User::ROLE_CUSTOMER)
            ->where('is_demo', false)
            ->whereNull('claim_token')
            ->count();

        $totalBusinesses = (int) (clone $realBusinessesBase)->count();
        $activeBusinesses = (int) (clone $realBusinessesBase)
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
            'total_scans' => (int) QrScan::query()->whereHas('business.user', fn ($q) => $q->where('is_demo', false))->count(),
            'total_revenue' => (int) (clone $paidOrdersQuery)->sum('amount'),
            'total_paid_orders' => (int) (clone $paidOrdersQuery)->count(),
            'door_to_door_count' => (int) (clone $realBusinessesBase)->where('acquisition_channel', Business::CHANNEL_DOOR_TO_DOOR)->count(),
            'door_to_door_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_DOOR_TO_DOOR)->sum('amount'),
            'marketplace_count' => (int) (clone $realBusinessesBase)->where('acquisition_channel', Business::CHANNEL_MARKETPLACE)->count(),
            'marketplace_revenue' => (int) (clone $paidOrdersQuery)->where('channel', Order::CHANNEL_MARKETPLACE)->sum('amount'),
            'web_count' => (int) (clone $realBusinessesBase)->where('acquisition_channel', Business::CHANNEL_WEB_SELF_SERVICE)->count(),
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
                'payment_proof_url' => $o->paymentProofUrl(),
                'customer_name' => $o->user?->name,
                'customer_email' => $o->user?->email,
                'business_id' => $o->business_id,
                'business_name' => $o->business?->name,
                'created_at_human' => $o->created_at?->diffForHumans(),
            ]);

        $recentBusinesses = (clone $realBusinessesBase)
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
            'physical_queue_count' => (int) Order::query()
                ->where('status', Order::STATUS_PAID)
                ->where('fulfillment_type', Order::FULFILLMENT_TYPE_PHYSICAL_NFC)
                ->whereIn('fulfillment_status', [Order::FULFILLMENT_PENDING_PRODUCTION, Order::FULFILLMENT_PRINTING_NFC])
                ->count(),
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
                'is_physical_nfc' => $o->isPhysicalNfc(),
                'payment_method' => $o->payment_method,
                'payment_proof_note' => $o->payment_proof_note,
                'payment_proof_url' => $o->paymentProofUrl(),
                'shipping_city' => $o->shipping_city,
                'customer_name' => $o->user?->name,
                'customer_email' => $o->user?->email,
                'business_id' => $o->business_id,
                'business_name' => $o->business?->name,
                'created_at_human' => $o->created_at?->diffForHumans(),
            ]);

        $physicalQueue = Order::query()
            ->with(['user', 'business.activeQrCard', 'qrCard'])
            ->where('status', Order::STATUS_PAID)
            ->where('fulfillment_type', Order::FULFILLMENT_TYPE_PHYSICAL_NFC)
            ->orderByRaw("CASE fulfillment_status WHEN 'pending_production' THEN 0 WHEN 'printing_and_nfc' THEN 1 WHEN 'shipped' THEN 2 ELSE 3 END")
            ->latest('paid_at')
            ->limit(30)
            ->get()
            ->map(function (Order $o) {
                $card = $o->qrCard ?: $o->business?->activeQrCard;
                $nfcUrl = $card ? $card->scan_url : ($o->business?->public_review_url ?: '');

                return [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'amount' => $o->amount,
                    'fulfillment_status' => $o->fulfillment_status,
                    'business_id' => $o->business_id,
                    'business_name' => $o->business?->name,
                    'customer_name' => $o->user?->name,
                    'shipping_name' => $o->shipping_name ?: $o->user?->name,
                    'shipping_phone' => $o->shipping_phone ?: ($o->user?->phone ?: $o->business?->phone),
                    'shipping_address' => $o->shipping_address,
                    'shipping_city' => $o->shipping_city,
                    'shipping_postal_code' => $o->shipping_postal_code,
                    'shipping_notes' => $o->shipping_notes,
                    'shipping_courier' => $o->shipping_courier,
                    'shipping_tracking_number' => $o->shipping_tracking_number,
                    'qr_code' => $card?->code,
                    'nfc_url' => $nfcUrl,
                    'paid_at' => $o->paid_at?->translatedFormat('d M Y, H:i'),
                    'shipped_at' => $o->shipped_at?->translatedFormat('d M Y, H:i'),
                    'shipping_whatsapp_url' => $this->buildShippingWhatsAppUrl($o, $nfcUrl),
                ];
            });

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
            ->paginate(20)
            ->withQueryString()
            ->through(function (Order $o) use ($provisioning) {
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
                    'fulfillment_type' => $o->fulfillment_type,
                    'fulfillment_status' => $o->fulfillment_status,
                    'is_physical_nfc' => $o->isPhysicalNfc(),
                    'shipping_courier' => $o->shipping_courier,
                    'shipping_tracking_number' => $o->shipping_tracking_number,
                    'amount' => $o->amount,
                    'status' => $o->status,
                    'payment_method' => $o->payment_method,
                    'external_ref' => $o->external_ref,
                    'payment_proof_note' => $o->payment_proof_note,
                    'payment_proof_url' => $o->paymentProofUrl(),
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
            'physicalQueue' => $physicalQueue,
            'orders' => [
                'data' => $orders->items(),
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
                'prev_page_url' => $orders->previousPageUrl(),
                'next_page_url' => $orders->nextPageUrl(),
            ],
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

        $fresh = $order->fresh();
        $extra = $fresh->isPhysicalNfc()
            ? ' Masuk ke Antrean Produksi & Kirim Akrilik + NFC.'
            : ($fresh->quota_granted > 0 ? " Kuota {$fresh->quota_granted} barcode usaha aktif." : '');

        return back()->with(
            'success',
            "Pembayaran {$order->order_number} disetujui! QR Code untuk \"{$order->business?->name}\" sekarang AKTIF.{$extra}"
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

    public function updateFulfillment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'fulfillment_status' => [
                'required',
                'string',
                'in:pending_production,printing_and_nfc,shipped,delivered',
            ],
            'shipping_courier' => ['nullable', 'string', 'max:60'],
            'shipping_tracking_number' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $validated['fulfillment_status'];
        $courier = isset($validated['shipping_courier']) ? trim((string) $validated['shipping_courier']) : null;
        $tracking = isset($validated['shipping_tracking_number']) ? trim((string) $validated['shipping_tracking_number']) : null;

        $order->forceFill([
            'fulfillment_status' => $status,
            'shipping_courier' => $courier !== '' ? $courier : $order->shipping_courier,
            'shipping_tracking_number' => $tracking !== '' ? $tracking : $order->shipping_tracking_number,
            'shipped_at' => in_array($status, [Order::FULFILLMENT_SHIPPED, Order::FULFILLMENT_DELIVERED], true)
                ? ($order->shipped_at ?: now())
                : $order->shipped_at,
            'delivered_at' => $status === Order::FULFILLMENT_DELIVERED
                ? ($order->delivered_at ?: now())
                : $order->delivered_at,
        ])->save();

        return back()->with('success', "Status pengiriman {$order->order_number} berhasil diperbarui.");
    }

    public function regenerateClaimLink(User $user): RedirectResponse
    {
        if ($user->isStaff()) {
            return back()->with('error', 'Akun staff tidak memerlukan tautan klaim.');
        }

        $user->issueClaimToken(30);

        return back()->with('success', "Tautan klaim akun baru untuk {$user->name} berhasil dibuat (aktif 30 hari).");
    }

    protected function buildShippingWhatsAppUrl(Order $order, string $nfcUrl): ?string
    {
        $rawPhone = (string) ($order->shipping_phone ?: $order->user?->phone ?: $order->business?->phone);
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if (! $digits) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        $name = $order->shipping_name ?: ($order->user?->name ?: 'Kak');
        $bizName = $order->business?->name ?: 'usaha Anda';
        $brandName = (string) app(SiteConfigService::class)->get('brand_name', config('app.name'));

        $lines = [
            "Halo {$name}, update pesanan *Stand Akrilik + NFC {$brandName}* untuk *{$bizName}* ({$order->order_number}):",
            '',
        ];

        if ($order->fulfillment_status === Order::FULFILLMENT_SHIPPED || $order->fulfillment_status === Order::FULFILLMENT_DELIVERED) {
            $lines[] = 'Status: *Sudah Dikirim*';
            if ($order->shipping_courier) {
                $lines[] = "Kurir: *{$order->shipping_courier}*";
            }
            if ($order->shipping_tracking_number) {
                $lines[] = "No. Resi: `{$order->shipping_tracking_number}`";
            }
            $lines[] = '';
            $lines[] = 'Begitu stand tiba, langsung taruh di kasir — Chip NFC & QR sudah aktif otomatis tanpa perlu setting ulang!';
        } elseif ($order->fulfillment_status === Order::FULFILLMENT_PRINTING_NFC) {
            $lines[] = 'Status: *Sedang Dicetak & Program Chip NFC*';
            $lines[] = 'Pesanan Anda sedang diproses cetak & penulisan chip NFC. Nomor resi akan kami kirimkan segera setelah diserahkan ke kurir.';
        } else {
            $lines[] = 'Status: *Pembayaran Diterima — Masuk Antrean Cetak & NFC*';
            $lines[] = 'Sambil menunggu stand fisik dikirim, QR & PDF digital Anda sudah bisa langsung dipakai di dashboard.';
        }

        if ($nfcUrl !== '') {
            $lines[] = '';
            $lines[] = "Link QR/NFC Aktif: {$nfcUrl}";
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode(implode("\n", $lines));
    }
}
