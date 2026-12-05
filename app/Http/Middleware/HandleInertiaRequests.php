<?php

namespace App\Http\Middleware;

use App\Services\SiteConfigService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        protected SiteConfigService $siteConfig,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $site = $this->siteConfig->publicBranding();

        return [
            ...parent::share($request),
            'appName' => $site['brand_name'] ?: config('app.name', 'Keluh Kesah'),
            'site' => $site,
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'phone' => $request->user()->phone,
                    'role' => $request->user()->role,
                    'is_staff' => $request->user()->isStaff(),
                    'is_admin' => $request->user()->isAdmin(),
                    'is_demo' => $request->user()->isDemo(),
                    'digital_qr_quota' => (int) $request->user()->digital_qr_quota,
                    'digital_qr_quota_total' => (int) $request->user()->digital_qr_quota_total,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
