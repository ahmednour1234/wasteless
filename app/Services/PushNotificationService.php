<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerDeviceToken;
use App\Models\PushNotificationLog;

class PushNotificationService
{
    /** data.type values the app routes on. */
    public const TYPE_ORDER_STATUS     = 'order_status';
    public const TYPE_NEW_BUNDLE       = 'new_bundle';
    public const TYPE_FAVOURITE_BUNDLE = 'favourite_bundle';

    /** Offer-type notifications share the 1-per-customer-per-day cap. */
    private const OFFER_TYPES = [self::TYPE_NEW_BUNDLE, self::TYPE_FAVOURITE_BUNDLE];

    public function __construct(private FcmClient $fcm)
    {
    }

    /* ------------------------------------------------------------------ *
     |  Texts (EN / AR). {store}, {bundle}, {day}, {time} are replaced.    |
     * ------------------------------------------------------------------ */

    private const TEXTS = [
        // order status => [locale => [title, body]]
        'order.confirmed' => [
            'en' => ['Order confirmed', 'Your {bundle} from {store} is reserved. Collect it {day} {time}.'],
            'ar' => ['تم تأكيد طلبك', 'تم حجز {bundle} من {store}. استلمه {day} الساعة {time}.'],
        ],
        'order.collected' => [
            'en' => ['Enjoy your food!', "Thanks for rescuing {bundle}. Tap to rate {store}."],
            'ar' => ['بالهناء والشفاء!', 'شكراً لإنقاذك {bundle}. اضغط لتقييم {store}.'],
        ],
        'order.cancelled' => [
            'en' => ['Order cancelled', '{store} cancelled your {bundle}. Your refund is on its way.'],
            'ar' => ['تم إلغاء طلبك', 'ألغى {store} طلب {bundle}. سيتم استرداد المبلغ.'],
        ],
        'order.refunded' => [
            'en' => ['Refund sent', 'We refunded {amount} for {bundle}.'],
            'ar' => ['تم الاسترداد', 'تم استرداد {amount} مقابل {bundle}.'],
        ],
        'order.expired' => [
            'en' => ['Missed collection', 'Your {bundle} pickup window has ended.'],
            'ar' => ['فاتك موعد الاستلام', 'انتهى وقت استلام {bundle}.'],
        ],
        'bundle.favourite_store' => [
            'en' => ['New from {store}', "{bundle} just dropped. Grab it before it's gone!"],
            'ar' => ['جديد من {store}', '{bundle} متوفر الآن. احجزه قبل أن ينفد!'],
        ],
        'bundle.new' => [
            'en' => ['New bundle near you', '{bundle} at {store}, from {price}.'],
            'ar' => ['باقة جديدة بالقرب منك', '{bundle} من {store} ابتداءً من {price}.'],
        ],
    ];

    /* ------------------------------------------------------------------ *
     |  Public entry points                                                |
     * ------------------------------------------------------------------ */

    /**
     * Events 1–5: an order was confirmed or changed status.
     * $status: confirmed | collected | cancelled | expired | refunded
     */
    public function orderStatus(Customer $customer, int $orderId, string $status, array $replacements): void
    {
        if (! $customer->wantsNotification('order_updates')) {
            return;
        }

        $this->deliver(
            $customer,
            textKey: "order.{$status}",
            replacements: $replacements,
            data: [
                'type'     => self::TYPE_ORDER_STATUS,
                'order_id' => $orderId,
                // 'confirmed' is shown while GET /user/orders reports 'pending'
                'status'   => $status === 'confirmed' ? 'pending' : $status,
            ],
            channelId: 'orders',
            highPriority: true,
            type: self::TYPE_ORDER_STATUS,
        );
    }

    /**
     * Event 6: a store the customer favourites published a bundle.
     */
    public function favouriteStoreBundle(Customer $customer, int $bundleId, int $companyId, array $replacements): void
    {
        if (! $customer->wantsNotification('favourite_stores') || $this->offerCapped($customer->id, $bundleId)) {
            return;
        }

        $this->deliver(
            $customer,
            textKey: 'bundle.favourite_store',
            replacements: $replacements,
            data: ['type' => self::TYPE_FAVOURITE_BUNDLE, 'bundle_id' => $bundleId],
            channelId: 'offers',
            highPriority: false,
            type: self::TYPE_FAVOURITE_BUNDLE,
            bundleId: $bundleId,
        );
    }

    /**
     * Event 7: a bundle was published (general audience).
     */
    public function newBundle(Customer $customer, int $bundleId, int $companyId, array $replacements): void
    {
        if (! $customer->wantsNotification('new_bundles') || $this->offerCapped($customer->id, $bundleId)) {
            return;
        }

        $this->deliver(
            $customer,
            textKey: 'bundle.new',
            replacements: $replacements,
            data: ['type' => self::TYPE_NEW_BUNDLE, 'bundle_id' => $bundleId, 'company_id' => $companyId],
            channelId: 'offers',
            highPriority: false,
            type: self::TYPE_NEW_BUNDLE,
            bundleId: $bundleId,
        );
    }

    /**
     * Quiet hours for offer notifications: 22:00–09:00 Beirut time.
     */
    public function inQuietHours(): bool
    {
        $hour = now('Asia/Beirut')->hour;

        return $hour >= 22 || $hour < 9;
    }

    /* ------------------------------------------------------------------ *
     |  Internals                                                          |
     * ------------------------------------------------------------------ */

    /**
     * Offer cap: at most 1 offer notification per customer per day, and
     * never the same bundle to the same customer twice.
     */
    private function offerCapped(int $customerId, int $bundleId): bool
    {
        $sentToday = PushNotificationLog::where('customer_id', $customerId)
            ->whereIn('type', self::OFFER_TYPES)
            ->whereNull('error')
            ->where('created_at', '>=', now('Asia/Beirut')->startOfDay()->utc())
            ->exists();

        if ($sentToday) {
            return true;
        }

        return PushNotificationLog::where('customer_id', $customerId)
            ->where('bundle_id', $bundleId)
            ->whereNull('error')
            ->exists();
    }

    /** Send to every device of the customer, in the device's language, and log. */
    private function deliver(
        Customer $customer,
        string $textKey,
        array $replacements,
        array $data,
        string $channelId,
        bool $highPriority,
        string $type,
        ?int $bundleId = null
    ): void {
        $texts = self::TEXTS[$textKey] ?? null;
        if (! $texts) {
            return;
        }

        foreach ($customer->deviceTokens as $device) {
            [$title, $body] = $texts[$device->locale] ?? $texts['en'];

            $title = strtr($title, $replacements);
            $body  = strtr($body, $replacements);

            $result = $this->fcm->send($device->token, $title, $body, $data, $channelId, $highPriority);

            if ($result['status'] === FcmClient::UNREGISTERED) {
                $device->delete();
            }

            PushNotificationLog::create([
                'customer_id'    => $customer->id,
                'type'           => $type,
                'bundle_id'      => $bundleId,
                'title'          => $title,
                'body'           => $body,
                'fcm_message_id' => $result['message_id'] ?? null,
                'error'          => $result['status'] === FcmClient::SENT ? null : ($result['error'] ?? 'failed'),
            ]);
        }
    }
}
