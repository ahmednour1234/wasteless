<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'email_verified_at')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->timestamp('email_verified_at')->nullable()->after('email');
            });
        }

        // Existing customers registered before verification existed: treat as verified
        // so they are not locked out of login.
        DB::table('customers')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        if (! Schema::hasTable('customer_email_codes')) {
            Schema::create('customer_email_codes', function (Blueprint $table) {
                $table->id();
                $table->string('email')->index();
                $table->string('type', 20); // 'verify' | 'reset'
                $table->string('code_hash', 64);
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();

                $table->index(['email', 'type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_email_codes');

        if (Schema::hasColumn('customers', 'email_verified_at')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }
};
