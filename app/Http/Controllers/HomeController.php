<?php

namespace App\Http\Controllers;

use App\Services\QrCodeService;
use App\Services\SiteConfigService;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(QrCodeService $qrCodeService, SiteConfigService $siteConfig): Response
    {
        $showcaseUrl = route('public.review.demo');

        $paymentDriver = $siteConfig->paymentDriver();
        $paymentMethodsLabel = match (true) {
            $paymentDriver === 'doku' && $siteConfig->dokuPaymentScope() === 'qris_only' => 'QRIS (Semua m-Banking & e-Wallet)',
            $paymentDriver === 'doku' && $siteConfig->dokuPaymentScope() === 'qris_ewallet' => 'QRIS, OVO, DANA & ShopeePay',
            $paymentDriver === 'doku' => 'QRIS, e-Wallet & Virtual Account',
            default => trim((string) ($siteConfig->manualPaymentInfo()['bank_name'] ?? '')) ?: 'Transfer Bank / QRIS',
        };

        return Inertia::render('Welcome', [
            'demoBusiness' => [
                'name' => 'Kopi Senja Nusantara',
                'category' => 'Cafe & Restoran',
                'slug' => 'demo-showcase',
                'public_review_url' => $showcaseUrl,
                'brand_color' => '#065F46',
            ],
            'demoQrSvg' => $qrCodeService->generateSvg($showcaseUrl, 220, '#111827'),
            'salesPlans' => array_values($siteConfig->activePlans()),
            'paymentMethodsLabel' => $paymentMethodsLabel,
        ]);
    }
}
