<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_device_tokens')) {
            Schema::create('customer_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $table->string('token', 512)->unique();
                $table->string('platform', 10)->default('android'); // android | ios
                $table->string('locale', 5)->default('en');         // en | ar
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('customers', 'notification_settings')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->json('notification_settings')->nullable()->after('remember_token');
            });
        }

        if (! Schema::hasTable('push_notification_logs')) {
            Schema::create('push_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->index();
                $table->string('type', 40);               // order_status, collection_reminder, new_bundle, favourite_bundle, loyalty
                $table->unsignedBigInteger('bundle_id')->nullable()->index();
                $table->string('title');
                $table->string('body', 512);
                $table->string('fcm_message_id')->nullable();
                $table->string('error', 512)->nullable();
                $table->timestamps();

                $table->index(['customer_id', 'type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_notification_logs');
        Schema::dropIfExists('customer_device_tokens');

        if (Schema::hasColumn('customers', 'notification_settings')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('notification_settings');
            });
        }
    }
};
