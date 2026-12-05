<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\QrCard;
use App\Models\QrScan;
use App\Models\ReviewFeedback;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = (string) env('ADMIN_SEED_EMAIL', 'admin@keluhkesah.my.id');
        $adminPassword = (string) env('ADMIN_SEED_PASSWORD', '');

        if ($adminPassword === '') {
            $adminPassword = \Illuminate\Support\Str::random(24);
        }

        $owner = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Admin Keluh Kesah',
                'password' => $adminPassword,
                'role' => User::ROLE_ADMIN,
                'is_demo' => false,
            ],
        );

        if ($owner->role !== User::ROLE_ADMIN) {
            $owner->forceFill(['role' => User::ROLE_ADMIN, 'is_demo' => false])->save();
        }

        if (QrCard::query()->count() === 0) {
            for ($i = 0; $i < 6; $i++) {
                QrCard::create([
                    'batch_name' => 'BATCH-STARTER-01',
                    'code' => QrCard::generateUniqueCode(),
                    'activation_pin' => QrCard::generatePin(),
                    'status' => QrCard::STATUS_UNCLAIMED,
                    'notes' => 'Stok awal Door-to-Door & Marketplace',
                ]);
            }
        }

        $kopi = Business::firstOrCreate(
            ['slug' => 'kopi-senja-nusantara'],
            [
                'user_id' => $owner->id,
                'name' => 'Kopi Senja Nusantara',
                'category' => 'Cafe & Restoran',
                'address' => 'Jl. Kemang Raya No. 48, Jakarta Selatan',
                'phone' => '0812-3456-7890',
                'google_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
                'google_review_url' => null,
                'welcome_message' => 'Terima kasih sudah ngopi di Kopi Senja Nusantara! Ulasan Anda di Google sangat membantu UMKM kami berkembang.',
                'brand_color' => '#0F766E',
                'redirect_mode' => 'landing',
                'is_active' => true,
            ],
        );

        $barber = Business::firstOrCreate(
            ['slug' => 'barbershop-tuan-muda'],
            [
                'user_id' => $owner->id,
                'name' => 'Barbershop Tuan Muda',
                'category' => 'Salon & Barbershop',
                'address' => 'Jl. Braga No. 112, Bandung',
                'phone' => '0819-8765-4321',
                'google_place_id' => 'ChIJ2eUgeAK6j4ARbn5u_wAGqWA',
                'google_review_url' => null,
                'welcome_message' => 'Puas dengan potongan rambut hari ini? Scan & tulis ulasan singkat Anda di Google!',
                'brand_color' => '#1C1917',
                'redirect_mode' => 'landing',
                'is_active' => true,
            ],
        );

        // Seed sample 14-day scans and feedbacks if not already populated
        if ($kopi->qrScans()->count() === 0) {
            $sampleComments = [
                ['name' => 'Rina Putri', 'rating' => 5, 'comment' => 'Kopi susu gula arennya mantap banget, barista ramah dan tempatnya nyaman buat kerja.', 'google' => true],
                ['name' => 'Dimas Pratama', 'rating' => 5, 'comment' => 'Pelayanan cepat, Wi-Fi kencang, pastry fresh. Pasti balik lagi!', 'google' => true],
                ['name' => 'Siti Rahma', 'rating' => 4, 'comment' => 'Rasa kopi enak, cuma parkir agak penuh pas jam sore.', 'google' => true],
                ['name' => 'Andi Wijaya', 'rating' => 5, 'comment' => 'Manual brew V60 Toraja-nya juara!', 'google' => true],
                ['name' => 'Nadia Kusuma', 'rating' => 3, 'comment' => 'AC di pojok agak kurang dingin, semoga bisa dicek ya.', 'google' => false],
            ];

            $totalScans = 0;
            $totalClicks = 0;

            for ($day = 13; $day >= 0; $day--) {
                $date = Carbon::today()->subDays($day);
                $dailyScans = rand(3, 9);

                for ($i = 0; $i < $dailyScans; $i++) {
                    $clicked = rand(1, 100) <= 72;
                    $timestamp = $date->copy()->setTime(rand(9, 21), rand(0, 59));

                    QrScan::create([
                        'business_id' => $kopi->id,
                        'ip_hash' => hash('sha256', 'seed-kopi-'.$day.'-'.$i),
                        'device_type' => $i % 5 === 0 ? 'desktop' : 'mobile',
                        'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)',
                        'clicked_google' => $clicked,
                        'clicked_google_at' => $clicked ? $timestamp->copy()->addSeconds(18) : null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);

                    $totalScans++;
                    if ($clicked) {
                        $totalClicks++;
                    }
                }
            }

            $kopi->forceFill([
                'scans_count' => $totalScans,
                'google_clicks_count' => $totalClicks,
            ])->save();

            foreach ($sampleComments as $idx => $item) {
                $ts = Carbon::now()->subHours(($idx + 1) * 9);
                ReviewFeedback::create([
                    'business_id' => $kopi->id,
                    'reviewer_name' => $item['name'],
                    'rating' => $item['rating'],
                    'comment' => $item['comment'],
                    'redirected_to_google' => $item['google'],
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ]);
            }
        }

        if ($barber->qrScans()->count() === 0) {
            $totalScans = 0;
            $totalClicks = 0;

            for ($day = 10; $day >= 0; $day--) {
                $date = Carbon::today()->subDays($day);
                $dailyScans = rand(1, 5);

                for ($i = 0; $i < $dailyScans; $i++) {
                    $clicked = rand(1, 100) <= 68;
                    $timestamp = $date->copy()->setTime(rand(10, 20), rand(0, 59));

                    QrScan::create([
                        'business_id' => $barber->id,
                        'ip_hash' => hash('sha256', 'seed-barber-'.$day.'-'.$i),
                        'device_type' => 'mobile',
                        'user_agent' => 'Mozilla/5.0 (Linux; Android 15)',
                        'clicked_google' => $clicked,
                        'clicked_google_at' => $clicked ? $timestamp->copy()->addSeconds(12) : null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);

                    $totalScans++;
                    if ($clicked) {
                        $totalClicks++;
                    }
                }
            }

            $barber->forceFill([
                'scans_count' => $totalScans,
                'google_clicks_count' => $totalClicks,
            ])->save();

            ReviewFeedback::create([
                'business_id' => $barber->id,
                'reviewer_name' => 'Fajar Nugroho',
                'rating' => 5,
                'comment' => 'Potongan fade rapi banget, capster detail dan bersih.',
                'redirected_to_google' => true,
            ]);
        }
    }
}
