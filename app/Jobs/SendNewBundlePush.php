<?php

namespace App\Jobs;

use App\Models\Bundle;
use App\Models\Customer;
use App\Models\Favourite;
use App\Services\PushNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Events 6 + 7: a store published a new bundle.
 *  - Customers who favourited that store's bundles get the favourite-store text.
 *  - Everyone else with the new_bundles switch on gets the general text.
 * Offer rules (1/customer/day, never the same bundle twice, quiet hours)
 * are enforced in PushNotificationService / here.
 */
class SendNewBundlePush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $bundleId)
    {
    }

    public function handle(PushNotificationService $push): void
    {
        $bundle = Bundle::with('company')->find($this->bundleId);

        if (! $bundle || ! $bundle->active) {
            return;
        }

        // Quiet hours 22:00–09:00 Beirut: hold the whole job until 09:00.
        if ($push->inQuietHours()) {
            $nine = now('Asia/Beirut')->hour < 9
                ? now('Asia/Beirut')->setTime(9, 0)
                : now('Asia/Beirut')->addDay()->setTime(9, 0);

            static::dispatch($this->bundleId)->delay($nine->utc());
            return;
        }

        $replacements = [
            '{bundle}' => $bundle->name,
            '{store}'  => $bundle->company->name ?? 'a store near you',
            '{price}'  => '$' . number_format($bundle->price_after_discount ?? $bundle->price, 2),
        ];

        // Event 6: customers who favourited any bundle of this company.
        $favouriteCustomerIds = Favourite::whereHas('bundle', fn ($q) => $q->where('company_id', $bundle->company_id))
            ->distinct()
            ->pluck('user_id');

        Customer::whereIn('id', $favouriteCustomerIds)
            ->with('deviceTokens')
            ->chunkById(200, function ($customers) use ($push, $bundle, $replacements) {
                foreach ($customers as $customer) {
                    $push->favouriteStoreBundle($customer, $bundle->id, $bundle->company_id, $replacements);
                }
            });

        // Event 7: everyone else who has device tokens (switch checked in the service).
        Customer::whereNotIn('id', $favouriteCustomerIds)
            ->whereHas('deviceTokens')
            ->with('deviceTokens')
            ->chunkById(200, function ($customers) use ($push, $bundle, $replacements) {
                foreach ($customers as $customer) {
                    $push->newBundle($customer, $bundle->id, $bundle->company_id, $replacements);
                }
            });
    }
}
