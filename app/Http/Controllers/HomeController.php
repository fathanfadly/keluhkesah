<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\QrCodeService;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(QrCodeService $qrCodeService): Response
    {
        $showcaseUrl = route('public.review.demo');

        return Inertia::render('Welcome', [
            'demoBusiness' => [
                'name' => 'Kopi Senja Nusantara',
                'category' => 'Cafe & Restoran',
                'slug' => 'demo-showcase',
                'public_review_url' => $showcaseUrl,
                'brand_color' => '#065F46',
            ],
            'demoQrSvg' => $qrCodeService->generateSvg($showcaseUrl, 220, '#111827'),
            'salesPlans' => array_values(config('sales.plans', [])),
        ]);
    }
}
