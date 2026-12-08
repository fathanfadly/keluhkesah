<?php

namespace App\Http\Controllers;

use App\Services\SiteConfigService;
use Inertia\Inertia;
use Inertia\Response;

class LegalPageController extends Controller
{
    public function terms(SiteConfigService $siteConfig): Response
    {
        return $this->renderDocument('terms', $siteConfig);
    }

    public function privacy(SiteConfigService $siteConfig): Response
    {
        return $this->renderDocument('privacy', $siteConfig);
    }

    public function refund(SiteConfigService $siteConfig): Response
    {
        return $this->renderDocument('refund', $siteConfig);
    }

    protected function renderDocument(string $docType, SiteConfigService $siteConfig): Response
    {
        $plans = array_values($siteConfig->activePlans());

        return Inertia::render('Public/LegalPage', [
            'docType' => $docType,
            'updatedDate' => now()->locale('id')->translatedFormat('d F Y'),
            'plans' => array_map(fn (array $plan) => [
                'name' => $plan['name'] ?? '',
                'price' => (int) ($plan['price'] ?? 0),
                'quota' => (int) ($plan['quota'] ?? 1),
                'fulfillment_type' => $plan['fulfillment_type'] ?? 'digital',
            ], $plans),
        ]);
    }
}
