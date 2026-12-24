<?php

namespace App\Console\Commands;

use App\Models\Bundle;
use App\Models\Customer;
use App\Models\PushNotificationLog;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;

class PushTest extends Command
{
    protected $signature = 'push:test {customer_id} {type=confirmed}
        {--bundle_id= : Bundle to reference (defaults to the latest active bundle)}';

    protected $description = 'Send a test push notification to a customer. '
        . 'Types: confirmed, collected, cancelled, expired, refunded, favourite_store, new_bundle';

    public function handle(PushNotificationService $push): int
    {
        $customer = Customer::with('deviceTokens')->find($this->argument('customer_id'));

        if (! $customer) {
            $this->error('Customer not found.');
            return self::FAILURE;
        }

        if ($customer->deviceTokens->isEmpty()) {
            $this->error('Customer has no device tokens. The app must call POST /user/device-tokens first.');
            return self::FAILURE;
        }

        $bundle = $this->option('bundle_id')
            ? Bundle::with('company')->find($this->option('bundle_id'))
            : Bundle::with('company')->where('active', 1)->latest()->first();

        $replacements = [
            '{bundle}' => $bundle->name ?? 'Test Bundle',
            '{store}'  => $bundle->company->name ?? 'Test Store',
            '{day}'    => 'today',
            '{time}'   => now('Asia/Beirut')->format('H:i'),
            '{amount}' => '$9.99',
            '{price}'  => '$' . number_format($bundle->price_after_discount ?? $bundle->price ?? 9.99, 2),
        ];

        $type     = $this->argument('type');
        $bundleId = $bundle->id ?? 0;

        match ($type) {
            'confirmed', 'collected', 'cancelled', 'expired', 'refunded'
                => $push->orderStatus($customer, 0, $type, $replacements),
            'favourite_store'
                => $push->favouriteStoreBundle($customer, $bundleId, $bundle->company_id ?? 0, $replacements),
            'new_bundle'
                => $push->newBundle($customer, $bundleId, $bundle->company_id ?? 0, $replacements),
            default => $this->error("Unknown type '{$type}'."),
        };

        $log = PushNotificationLog::where('customer_id', $customer->id)->latest('id')->first();

        if ($log && $log->created_at->gt(now()->subMinute())) {
            $this->info($log->error
                ? "Logged with error: {$log->error}"
                : "Sent. FCM message: {$log->fcm_message_id}");
        } else {
            $this->warn('Nothing was sent — the matching settings switch may be off, '
                . 'or the offer cap / duplicate-bundle rule blocked it.');
        }

        return self::SUCCESS;
    }
}
