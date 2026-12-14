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
            $table->string('alasan_penarikan', 255)->nullable();
            $table->timestamp('ditarik_at')->nullable();
            $table->foreignId('ditarik_oleh')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('food_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ditarik_oleh');
            $table->dropColumn(['alasan_penarikan', 'ditarik_at']);
        });
    }
};
