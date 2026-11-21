<?php

namespace Database\Seeders;

use App\Models\Bundle;
use App\Models\Branch;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Bundles لكل category، متاحة من دلوقتي لحد 30/11 الساعة 23:59.
 *
 * التشغيل:  php artisan db:seed --class=CategoryBundlesUntilNov30Seeder
 * الحذف:    Bundle::where('name', 'LIKE', '[nov30]%')->delete();
 *
 * Idempotent: التشغيل أكتر من مرة بيحدّث نفس الـ bundles مش بيكررها.
 */
class CategoryBundlesUntilNov30Seeder extends Seeder
{
    private const TAG = '[nov30]';
    private const PER_CATEGORY = 3;

    public function run(): void
    {
        $tz  = config('app.timezone');
        $now = Carbon::now($tz);

        $endsAt = Carbon::create($now->year, 11, 30, 23, 59, 0, $tz);
        if ($endsAt->lessThanOrEqualTo($now)) {
            $endsAt->addYear();
        }

        $branches = Branch::query()->where('active', true)->orderBy('id')->get(['id', 'company_id']);
        if ($branches->isEmpty()) {
            $branches = Branch::query()->orderBy('id')->get(['id', 'company_id']);
        }
        if ($branches->isEmpty()) {
            $this->command?->warn('No branches found — run the main seeders first.');
            return;
        }

        $categories = Category::query()->orderBy('id')->get(['id', 'name', 'image']);
        if ($categories->isEmpty()) {
            $this->command?->warn('No categories found.');
            return;
        }

        $sizes   = ['Small', 'Medium', 'Large'];
        $prices  = [[6.00, 2.50], [10.00, 4.00], [15.00, 6.00]];
        $count   = 0;
        $branchI = 0;

        foreach ($categories as $category) {
            $label = $this->categoryLabel($category->name);

            for ($i = 0; $i < self::PER_CATEGORY; $i++) {
                $branch = $branches[$branchI++ % $branches->count()];
                [$price, $after] = $prices[$i % count($prices)];
                $size = $sizes[$i % count($sizes)];

                Bundle::updateOrCreate(
                    ['name' => self::TAG . " #{$category->id} {$label} Surprise Bag – {$size}"],
                    [
                        'company_id'           => $branch->company_id,
                        'branch_id'            => $branch->id,
                        'category_id'          => $category->id,
                        'image'                => $category->image,
                        'description'          => "A {$size} surprise bag of fresh {$label} items, available until 30/11.",
                        'price'                => $price,
                        'price_after_discount' => $after,
                        'stock'                => 20,
                        'active'               => true,
                        'opening_time'         => $now->copy()->startOfDay(),
                        'ended_time'           => $endsAt,
                    ],
                );
                $count++;
            }
        }

        $this->command?->info("Seeded {$count} bundles across {$categories->count()} categories, ending {$endsAt->toDateTimeString()}.");
    }

    /** category name ممكن تكون JSON مترجمة (en/ar) أو نص عادي. */
    private function categoryLabel($name): string
    {
        if (is_array($name)) {
            return (string) ($name['en'] ?? reset($name));
        }

        $decoded = json_decode((string) $name, true);
        if (is_array($decoded)) {
            return (string) ($decoded['en'] ?? reset($decoded));
        }

        return (string) $name;
    }
}
