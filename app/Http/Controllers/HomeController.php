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
        $demoBusiness = Business::query()
            ->where('is_active', true)
            ->orderByDesc('scans_count')
            ->first();

        $demoUrl = $demoBusiness
            ? $demoBusiness->public_review_url
            : url('/register');

        return Inertia::render('Welcome', [
            'demoBusiness' => $demoBusiness ? [
                'name' => $demoBusiness->name,
                'category' => $demoBusiness->category,
                'slug' => $demoBusiness->slug,
                'public_review_url' => $demoBusiness->public_review_url,
                'brand_color' => $demoBusiness->brand_color,
            ] : null,
            'demoQrSvg' => $qrCodeService->generateSvg($demoUrl, 220, '#111827'),
            'salesPlans' => array_values(config('sales.plans', [])),
        ]);
    }
}
