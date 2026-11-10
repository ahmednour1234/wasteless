<?php

namespace Database\Seeders;

use App\Models\Bundle;
use App\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Bundle بسعر 0.5$ لاختبار الدفع الحقيقي بأقل مبلغ.
 *
 * التشغيل:  php artisan db:seed --class=HalfDollarBundleSeeder
 * الحذف:    Bundle::where('name', '[test] 0.5$ Bundle')->delete();
 */
class HalfDollarBundleSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now(config('app.timezone'));

        $branch = Branch::query()->first();
        if (! $branch) {
            $this->command?->warn('No branch found — run the main seeders first.');
            return;
        }

        Bundle::updateOrCreate(
            ['name' => '[test] 0.5$ Bundle'],
            [
                'company_id'           => $branch->company_id,
                'branch_id'            => $branch->id,
                'category_id'          => \App\Models\Category::query()->value('id') ?? 1,
                'image'                => 'https://images.unsplash.com/photo-1519378058457-4c29a0a2efac?w=800',
                'description'          => 'Test bundle priced at $0.50 — safe to delete',
                'price'                => 0.50,
                'price_after_discount' => null,
                'stock'                => 100,
                'active'               => true,
                'opening_time'         => $now->copy()->startOfDay(),
                'ended_time'           => $now->copy()->addYear(),
            ],
        );
    }
}
