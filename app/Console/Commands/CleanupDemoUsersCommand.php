<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupDemoUsersCommand extends Command
{
    protected $signature = 'demo:cleanup
                            {--all-expired : Hapus semua akun demo yang sudah melewati demo_expires_at}
                            {--older-than-hours=24 : Fallback usia jam untuk akun demo tanpa demo_expires_at}';

    protected $description = 'Hapus akun demo sementara yang sudah kedaluwarsa beserta file media usahanya';

    public function handle(): int
    {
        $fallbackHours = max(1, (int) $this->option('older-than-hours'));
        $fallbackCutoff = now()->subHours($fallbackHours);

        $deletedCount = 0;

        User::query()
            ->with('businesses:id,user_id,logo_path,background_path')
            ->where('is_demo', true)
            ->where(function ($q) use ($fallbackCutoff): void {
                $q->where(function ($sub): void {
                    $sub->whereNotNull('demo_expires_at')
                        ->where('demo_expires_at', '<', now());
                })->orWhere(function ($sub) use ($fallbackCutoff): void {
                    $sub->whereNull('demo_expires_at')
                        ->where('created_at', '<', $fallbackCutoff);
                });
            })
            ->chunkById(50, function ($users) use (&$deletedCount): void {
                foreach ($users as $demoUser) {
                    foreach ($demoUser->businesses as $business) {
                        if ($business->logo_path) {
                            Storage::disk('public')->delete($business->logo_path);
                        }
                        if ($business->background_path) {
                            Storage::disk('public')->delete($business->background_path);
                        }
                    }

                    $demoUser->delete();
                    $deletedCount++;
                }
            });

        $this->info("Berhasil membersihkan {$deletedCount} akun demo kedaluwarsa.");

        return self::SUCCESS;
    }
}
