<?php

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
        Schema::table('food_posts', function (Blueprint $table) {
            $table->timestamp('batas_konsumsi')->useCurrent()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('food_posts', function (Blueprint $table) {
            $table->timestamp('batas_konsumsi')->useCurrent()->useCurrentOnUpdate()->change();
        });
    }
};
