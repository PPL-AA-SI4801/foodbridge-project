<?php

use App\Models\FoodCategory;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        foreach (FoodCategory::defaultNames() as $category) {
            FoodCategory::query()->firstOrCreate([
                'nama_kategori' => $category,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
