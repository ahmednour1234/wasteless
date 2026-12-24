<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Push-notification housekeeping: drop stale device tokens (60 days)
        // and old send logs (30 days).
        $schedule->call(function () {
            \App\Models\CustomerDeviceToken::where(function ($q) {
                $q->where('last_seen_at', '<', now()->subDays(60))
                  ->orWhere(fn ($q2) => $q2->whereNull('last_seen_at')->where('created_at', '<', now()->subDays(60)));
            })->delete();

            \App\Models\PushNotificationLog::where('created_at', '<', now()->subDays(30))->delete();
        })->daily()->name('push-housekeeping');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
