<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasIndex('product_images', 'product_images_gallery_lookup')) {
            Schema::table('product_images', fn (Blueprint $table) => $table->index(['product_id', 'color_id'], 'product_images_gallery_lookup'));
        }
        if (! Schema::hasColumn('product_images', 'is_primary')) {
            Schema::table('product_images', fn (Blueprint $table) => $table->boolean('is_primary')->default(false));
        }
        if (! Schema::hasColumn('product_images', 'sort_order')) {
            Schema::table('product_images', fn (Blueprint $table) => $table->unsignedInteger('sort_order')->default(0));
        }
        if (Schema::hasIndex('product_images', 'product_images_product_color_unique')) {
            DB::table('product_images')->update(['is_primary' => true]);
            Schema::table('product_images', fn (Blueprint $table) => $table->dropUnique('product_images_product_color_unique'));
        }
        if (! Schema::hasIndex('product_images', 'product_images_gallery_index')) {
            Schema::table('product_images', fn (Blueprint $table) => $table->index(['product_id', 'color_id', 'is_primary', 'sort_order'], 'product_images_gallery_index'));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('product_images')->select('product_id', 'color_id')->groupBy('product_id', 'color_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot remove product galleries while a color has multiple images.');
        }
        Schema::table('product_images', fn (Blueprint $table) => $table->unique(['product_id', 'color_id'], 'product_images_product_color_unique'));
        Schema::table('product_images', function (Blueprint $table): void {
            $table->dropIndex('product_images_gallery_index');
            $table->dropIndex('product_images_gallery_lookup');
            $table->dropColumn(['is_primary', 'sort_order']);
        });
    }
};
