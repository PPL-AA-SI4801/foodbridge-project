<?php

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
        Schema::table('food_posts', function (Blueprint $table): void {
            $table->string('lokasi_penjemputan')->nullable()->after('alamat');
        });

        FoodPost::query()
            ->whereNull('lokasi_penjemputan')
            ->chunkById(100, function ($foodPosts): void {
                foreach ($foodPosts as $foodPost) {
                    $donor = $foodPost->donor;

                    if ($donor === null) {
                        continue;
                    }

                    $foodPost->lokasi_penjemputan ??= $donor->nama_usaha;
                    $foodPost->save();
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('food_posts', function (Blueprint $table): void {
            $table->dropColumn('lokasi_penjemputan');
        });
    }
};
