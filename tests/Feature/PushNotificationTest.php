<?php

namespace Tests\Feature;

use App\Jobs\SendNewBundlePush;
use App\Jobs\SendOrderStatusPush;
use App\Models\Bundle;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerDeviceToken;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): array
    {
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.com',
            'phone' => '+96170000123', 'password' => 'Password1',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $token = $customer->createToken('user-token')->plainTextToken;

        return [$customer, $token];
    }

    public function test_device_token_upsert_moves_token_between_customers(): void
    {
        [$customer, $token] = $this->customer();

        $this->withToken($token)->postJson('/api/user/device-tokens', [
            'token' => 'fcm-abc', 'platform' => 'android', 'locale' => 'ar',
        ])->assertOk()->assertJson(['status' => true]);

        $this->assertSame($customer->id, CustomerDeviceToken::where('token', 'fcm-abc')->value('customer_id'));

        // Second customer logs in on the same phone: token moves.
        $other = Customer::create([
            'name' => 'Other', 'email' => 'other@example.com',
            'phone' => '+96170000124', 'password' => 'Password1',
        ]);
        $other->forceFill(['email_verified_at' => now()])->save();
        $otherToken = $other->createToken('user-token')->plainTextToken;

        // Sanctum caches the resolved user within one test; reset between requests.
        $this->app['auth']->forgetGuards();

        $this->withToken($otherToken)->postJson('/api/user/device-tokens', [
            'token' => 'fcm-abc', 'platform' => 'android', 'locale' => 'en',
        ])->assertOk();

        $this->assertSame(1, CustomerDeviceToken::count());
        $this->assertSame($other->id, CustomerDeviceToken::where('token', 'fcm-abc')->value('customer_id'));

        // Delete on logout.
        $this->withToken($otherToken)->deleteJson('/api/user/device-tokens', ['token' => 'fcm-abc'])
            ->assertOk();
        $this->assertSame(0, CustomerDeviceToken::count());
    }

    public function test_notification_settings_default_true_and_update(): void
    {
        [, $token] = $this->customer();

        $this->withToken($token)->getJson('/api/user/notification-settings')
            ->assertOk()
            ->assertJson([
                'order_updates'        => true,
                'collection_reminders' => true,
                'new_bundles'          => true,
                'favourite_stores'     => true,
            ]);

        $this->withToken($token)->putJson('/api/user/notification-settings', [
            'new_bundles' => false,
        ])->assertOk()->assertJson(['new_bundles' => false, 'order_updates' => true]);
    }

    public function test_order_lifecycle_dispatches_push_jobs(): void
    {
        Queue::fake();
        [$customer] = $this->customer();

        $order = Order::create([
            'customer_id' => $customer->id, 'status' => 'pending',
            'sub_total' => 10, 'total_discount' => 0, 'delivery' => 0,
            'address' => '', 'phone' => '', 'name' => '',
        ]);

        Queue::assertPushed(SendOrderStatusPush::class,
            fn ($job) => $job->orderId === $order->id && $job->status === 'confirmed');

        $order->update(['status' => 'cancelled']);

        Queue::assertPushed(SendOrderStatusPush::class,
            fn ($job) => $job->orderId === $order->id && $job->status === 'cancelled');
    }

    public function test_new_active_bundle_dispatches_push_job(): void
    {
        Queue::fake();

        $company = Company::create([
            'name' => 'Store', 'email' => 's@example.com', 'phone' => '+96170000199',
            'password' => 'Password1', 'active' => true,
        ]);

        $branch = \App\Models\Branch::create([
            'company_id' => $company->id, 'name' => 'Main', 'phone' => '1',
            'lat' => 33.9, 'lng' => 35.5, 'address' => 'Beirut', 'main' => 1, 'active' => 1,
        ]);

        $bundle = Bundle::create([
            'name' => 'Box', 'company_id' => $company->id, 'branch_id' => $branch->id,
            'price' => 10, 'stock' => 3, 'active' => true,
            'opening_time' => now()->addHour(), 'ended_time' => now()->addHours(3),
        ]);

        Queue::assertPushed(SendNewBundlePush::class, fn ($job) => $job->bundleId === $bundle->id);
    }
}
