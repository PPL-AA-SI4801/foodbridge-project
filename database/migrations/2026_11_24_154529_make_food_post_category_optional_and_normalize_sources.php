<?php

use App\Enums\FoodSource;
use App\Models\FoodCategory;
use App\Models\FoodPost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $categoryColumn = collect(Schema::getColumns('food_posts'))->firstWhere('name', 'category_id');

        if (($categoryColumn['nullable'] ?? true) !== true) {
            Schema::table('food_posts', function (Blueprint $table): void {
                $table->unsignedBigInteger('category_id')->nullable()->change();
            });
        }

        FoodPost::query()
            ->whereNull('sumber_makanan')
            ->orWhere('sumber_makanan', '')
            ->update(['sumber_makanan' => FoodSource::SisaKulinerKomersial->value]);

        FoodPost::query()
            ->whereNotIn('sumber_makanan', FoodSource::values())
            ->chunkById(100, function ($foodPosts): void {
                foreach ($foodPosts as $foodPost) {
                    $foodPost->update([
                        'sumber_makanan' => FoodSource::fromLegacyValue($foodPost->sumber_makanan)->value,
                    ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $fallbackCategory = FoodCategory::query()->first()
            ?? FoodCategory::query()->create(['nama_kategori' => 'Kategori Umum']);

        FoodPost::query()
            ->whereNull('category_id')
            ->update(['category_id' => $fallbackCategory->id]);

        $categoryColumn = collect(Schema::getColumns('food_posts'))->firstWhere('name', 'category_id');

        if (($categoryColumn['nullable'] ?? false) === true) {
            Schema::table('food_posts', function (Blueprint $table): void {
                $table->unsignedBigInteger('category_id')->nullable(false)->change();
            });
        }
    }
};
