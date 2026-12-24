<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\PushNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Events 1–5: tell the customer their order was confirmed or changed status.
 * Transactional: no daily cap, no quiet hours.
 */
class SendOrderStatusPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @param string $status confirmed | collected | cancelled | expired | refunded */
    public function __construct(public int $orderId, public string $status)
    {
    }

    public function handle(PushNotificationService $push): void
    {
        $order = Order::with(['customer.deviceTokens', 'details.bundle.company'])->find($this->orderId);

        if (! $order || ! $order->customer) {
            return;
        }

        $detail  = $order->details->first();
        $bundle  = $detail?->bundle;
        $company = $bundle?->company;

        $opening = $bundle?->opening_time ? \Carbon\Carbon::parse($bundle->opening_time, 'Asia/Beirut') : null;
        $amount  = round(($order->sub_total ?? 0) - ($order->total_discount ?? 0), 2);

        $push->orderStatus($order->customer, $order->id, $this->status, [
            '{bundle}' => $bundle->name ?? 'your order',
            '{store}'  => $company->name ?? 'the store',
            '{day}'    => $opening?->isToday() ? 'today' : ($opening?->format('d/m') ?? ''),
            '{time}'   => $opening?->format('H:i') ?? '',
            '{amount}' => '$' . number_format($amount, 2),
        ]);
    }
}
