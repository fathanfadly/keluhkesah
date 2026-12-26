<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\QrScan;
use App\Models\ReviewFeedback;
use App\Models\User;
use App\Services\ComplaintInsightService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoSessionController extends Controller
{
    /**
     * Create a brand-new, completely isolated ephemeral demo account for this visitor.
     * Demo accounts NEVER share data between visitors, NEVER have admin access,
     * and NEVER unlock real QR codes or PDF downloads.
     */
    public function start(Request $request, ComplaintInsightService $insightService): RedirectResponse
    {
        // Opportunistically clean up expired demo accounts (>24h old)
        User::query()
            ->with('businesses:id,user_id,logo_path,background_path')
            ->where('is_demo', true)
            ->whereNotNull('demo_expires_at')
            ->where('demo_expires_at', '<', now())
            ->limit(25)
            ->get()
            ->each(function (User $expired): void {
                foreach ($expired->businesses as $biz) {
                    if ($biz->logo_path) {
                        Storage::disk('public')->delete($biz->logo_path);
                    }
                    if ($biz->background_path) {
                        Storage::disk('public')->delete($biz->background_path);
                    }
                }
                $expired->delete();
            });

        $demoUser = DB::transaction(function () use ($insightService): User {
            $token = Str::lower(Str::random(10));

            $user = User::create([
                'name' => 'Pengguna Demo',
                'email' => "demo-{$token}@demo.keluhkesah.internal",
                'password' => Str::random(32),
                'role' => User::ROLE_CUSTOMER,
                'is_demo' => true,
                'demo_expires_at' => now()->addHours(24),
                'digital_qr_quota' => 0,
                'digital_qr_quota_total' => 0,
            ]);

            $business = $user->businesses()->create([
                'name' => 'Kopi Senja Demo',
                'slug' => Business::generateUniqueSlug('demo-kopi-'.$token),
                'category' => 'Cafe & Restoran',
                'address' => 'Jl. Kemang Raya No. 48, Jakarta Selatan',
                'phone' => '0812-0000-0000',
                'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
                'welcome_message' => 'Terima kasih sudah mampir! Ulasan jujur Anda sangat berarti untuk meningkatkan pelayanan kami.',
                'brand_color' => '#065F46',
                'redirect_mode' => 'landing',
                'is_active' => false,
                'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
                'payment_status' => Business::PAYMENT_UNPAID,
                'paid_at' => null,
            ]);

            // Seed isolated 7-day sample analytics for this demo user ONLY
            $totalScans = 0;
            $totalClicks = 0;

            for ($day = 6; $day >= 0; $day--) {
                $date = Carbon::today()->subDays($day);
                $dailyScans = 3 + (($day * 2) % 5);

                for ($i = 0; $i < $dailyScans; $i++) {
                    $clicked = ($i % 4) !== 0;
                    $ts = $date->copy()->setTime(10 + ($i % 10), ($i * 11) % 60);

                    QrScan::create([
                        'business_id' => $business->id,
                        'ip_hash' => hash('sha256', "demo-{$token}-{$day}-{$i}"),
                        'device_type' => $i % 5 === 0 ? 'desktop' : 'mobile',
                        'user_agent' => 'Demo Session Sample',
                        'clicked_google' => $clicked,
                        'clicked_google_at' => $clicked ? $ts->copy()->addSeconds(15) : null,
                        'created_at' => $ts,
                        'updated_at' => $ts,
                    ]);

                    $totalScans++;
                    if ($clicked) {
                        $totalClicks++;
                    }
                }
            }

            $business->forceFill([
                'scans_count' => $totalScans,
                'google_clicks_count' => $totalClicks,
            ])->save();

            $sampleFeedbacks = [
                ['name' => 'Rina Putri', 'rating' => 5, 'comment' => 'Kopi susu gula arennya enak, barista ramah dan tempatnya nyaman buat kerja.', 'google' => true],
                ['name' => 'Dimas Pratama', 'rating' => 5, 'comment' => 'Pelayanan cepat, Wi-Fi kencang, pastry fresh. Pasti balik lagi!', 'google' => true],
                ['name' => 'Siti Rahma', 'rating' => 4, 'comment' => 'Rasa kopi mantap, hanya area parkir agak penuh saat sore hari.', 'google' => true],
                ['name' => 'Nadia Kusuma', 'rating' => 2, 'comment' => 'AC di area pojok kurang dingin dan antrean kasir agak lama saat jam makan siang.', 'google' => false],
            ];

            foreach ($sampleFeedbacks as $idx => $item) {
                $ts = Carbon::now()->subHours(($idx + 1) * 7);
                ReviewFeedback::create([
                    'business_id' => $business->id,
                    'reviewer_name' => $item['name'],
                    'rating' => $item['rating'],
                    'comment' => $item['comment'],
                    'redirected_to_google' => $item['google'],
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ]);
            }

            $insightService->generate($business);

            return $user;
        });

        Auth::login($demoUser);
        $request->session()->regenerate();

        return redirect()
            ->route('dashboard')
            ->with('success', 'Anda masuk ke Ruang Demo Pribadi (khusus untuk Anda). Fitur unduh PDF & QR aktif hanya tersedia di akun berbayar.');
    }

    /**
     * Exit the temporary demo session, delete temporary demo data, and send visitor to Register.
     */
    public function exitToRegister(Request $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user && $user->isDemo()) {
            $user->load('businesses:id,user_id,logo_path,background_path');
            foreach ($user->businesses as $biz) {
                if ($biz->logo_path) {
                    Storage::disk('public')->delete($biz->logo_path);
                }
                if ($biz->background_path) {
                    Storage::disk('public')->delete($biz->background_path);
                }
            }
            $user->delete();
        }

        return redirect()
            ->route('register')
            ->with('success', 'Silakan buat akun permanen Anda untuk mengaktifkan QR Code & memilih paket.');
    }
}
