<?php

namespace Database\Seeders;

use App\Models\FoodCategory;
use Illuminate\Database\Seeder;

class FoodCategorySeeder extends Seeder
{
    /**
     * Seed the nutrition categories used by food posts.
     */
    public function run(): void
    {
        foreach (FoodCategory::defaultNames() as $category) {
            FoodCategory::query()->firstOrCreate([
                'nama_kategori' => $category,
            ]);
        }
    }
}
