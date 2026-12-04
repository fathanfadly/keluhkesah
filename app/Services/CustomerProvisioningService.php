<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Order;
use App\Models\QrCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerProvisioningService
{
    /**
     * Provision a customer User + active Business + paid Order (and optionally bind a QrCard).
     *
     * @param  array{
     *     customer_name: string,
     *     customer_email?: string|null,
     *     customer_phone?: string|null,
     *     business_name: string,
     *     category: string,
     *     address?: string|null,
     *     phone?: string|null,
     *     google_place_id?: string|null,
     *     google_review_url?: string|null,
     *     welcome_message?: string|null,
     *     brand_color?: string|null,
     *     redirect_mode?: string|null,
     *     logo_path?: string|null,
     *     background_path?: string|null,
     *     channel: string,
     *     marketplace_platform?: string|null,
     *     plan_code?: string|null,
     *     amount?: int|null,
     *     payment_method?: string|null,
     *     external_ref?: string|null,
     *     notes?: string|null,
     * }  $payload
     * @return array{user: User, business: Business, order: Order, qr_card: QrCard|null, claim_url: string|null, whatsapp_url: string|null}
     */
    public function provisionPaidBusiness(
        array $payload,
        ?QrCard $qrCard = null,
        ?User $actor = null,
    ): array {
        return DB::transaction(function () use ($payload, $qrCard, $actor): array {
            $email = isset($payload['customer_email']) ? strtolower(trim((string) $payload['customer_email'])) : '';
            $phone = isset($payload['customer_phone']) ? trim((string) $payload['customer_phone']) : '';

            $user = null;
            if ($email !== '') {
                $user = User::query()->where('email', $email)->first();
            }

            if (! $user) {
                $resolvedEmail = $email !== '' ? $email : $this->generatePlaceholderEmail($payload['business_name']);

                $user = User::create([
                    'name' => trim($payload['customer_name']),
                    'email' => $resolvedEmail,
                    'phone' => $phone !== '' ? $phone : null,
                    'role' => User::ROLE_CUSTOMER,
                    'password' => Str::random(24),
                ]);

                $user->issueClaimToken(30);
            } else {
                if ($phone !== '' && ! $user->phone) {
                    $user->forceFill(['phone' => $phone])->save();
                }

                // Re-issue claim token if this customer hasn't claimed or is a non-staff customer
                if (! $user->isStaff() && ! $user->claimAccountUrl()) {
                    $user->issueClaimToken(30);
                }
            }

            $channel = $payload['channel'];
            $externalRef = ! empty($payload['external_ref']) ? trim((string) $payload['external_ref']) : null;

            $business = $user->businesses()->create([
                'name' => trim($payload['business_name']),
                'slug' => Business::generateUniqueSlug($payload['business_name']),
                'category' => $payload['category'],
                'address' => ! empty($payload['address']) ? trim((string) $payload['address']) : null,
                'phone' => ! empty($payload['phone']) ? trim((string) $payload['phone']) : ($phone !== '' ? $phone : null),
                'google_place_id' => ! empty($payload['google_place_id']) ? trim((string) $payload['google_place_id']) : null,
                'google_review_url' => ! empty($payload['google_review_url']) ? trim((string) $payload['google_review_url']) : null,
                'welcome_message' => ! empty($payload['welcome_message'])
                    ? trim((string) $payload['welcome_message'])
                    : 'Terima kasih telah berkunjung! Bagikan pengalaman Anda di Google Review.',
                'brand_color' => $payload['brand_color'] ?? '#0F766E',
                'logo_path' => $payload['logo_path'] ?? null,
                'background_path' => $payload['background_path'] ?? null,
                'redirect_mode' => $payload['redirect_mode'] ?? 'landing',
                'is_active' => true,
                'acquisition_channel' => $channel,
                'payment_status' => Business::PAYMENT_PAID,
                'paid_at' => now(),
                'external_order_ref' => $externalRef,
            ]);

            if ($qrCard) {
                $qrCard->forceFill([
                    'status' => QrCard::STATUS_ACTIVE,
                    'business_id' => $business->id,
                    'activated_by_user_id' => $actor?->id ?? $user->id,
                    'activated_channel' => $channel,
                    'activated_at' => now(),
                ])->save();
            }

            $defaultPrice = (int) data_get(config('sales.plans.digital_qr'), 'price', 49000);
            $amount = isset($payload['amount']) ? max(0, (int) $payload['amount']) : $defaultPrice;

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $user->id,
                'business_id' => $business->id,
                'qr_card_id' => $qrCard?->id,
                'created_by_user_id' => $actor?->id ?? $user->id,
                'channel' => $channel,
                'marketplace_platform' => $payload['marketplace_platform'] ?? null,
                'plan_code' => $payload['plan_code'] ?? ($qrCard ? 'acrylic_stand' : 'digital_qr'),
                'amount' => $amount,
                'status' => Order::STATUS_PAID,
                'payment_method' => $payload['payment_method'] ?? ($channel === Business::CHANNEL_MARKETPLACE ? 'marketplace' : 'cash'),
                'external_ref' => $externalRef,
                'paid_at' => now(),
                'notes' => $payload['notes'] ?? null,
            ]);

            $claimUrl = $user->claimAccountUrl();
            $scanUrl = $qrCard ? $qrCard->scan_url : $business->public_review_url;

            return [
                'user' => $user,
                'business' => $business,
                'order' => $order,
                'qr_card' => $qrCard,
                'claim_url' => $claimUrl,
                'whatsapp_url' => $this->buildWhatsAppHandoffUrl(
                    phone: $phone !== '' ? $phone : (string) $business->phone,
                    customerName: $user->name,
                    businessName: $business->name,
                    scanUrl: $scanUrl,
                    claimUrl: $claimUrl,
                ),
            ];
        });
    }

    public function buildWhatsAppHandoffUrl(
        string $phone,
        string $customerName,
        string $businessName,
        string $scanUrl,
        ?string $claimUrl = null,
    ): ?string {
        $normalized = $this->normalizeIndonesianPhone($phone);
        if ($normalized === '') {
            return null;
        }

        $lines = [
            "Halo Kak *{$customerName}*! 👋",
            "QR Code Review Google untuk *{$businessName}* sudah *AKTIF* di Keluh Kesah.",
            '',
            "🔗 *Link Scan Pelanggan:*",
            $scanUrl,
        ];

        if ($claimUrl) {
            $lines[] = '';
            $lines[] = '🔐 *Akses Dashboard & Keluh Kesah (Atur Password):*';
            $lines[] = $claimUrl;
        }

        $lines[] = '';
        $lines[] = 'Terima kasih sudah menggunakan *Keluh Kesah*!';

        return 'https://wa.me/'.$normalized.'?text='.rawurlencode(implode("\n", $lines));
    }

    public function normalizeIndonesianPhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    protected function generatePlaceholderEmail(string $businessName): string
    {
        $base = Str::slug($businessName) ?: 'usaha';

        do {
            $candidate = $base.'-'.Str::lower(Str::random(5)).'@customer.keluhkesah.my.id';
        } while (User::query()->where('email', $candidate)->exists());

        return $candidate;
    }
}
