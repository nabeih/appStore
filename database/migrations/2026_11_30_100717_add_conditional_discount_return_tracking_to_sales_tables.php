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
        Schema::table('sale_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('discount_recovered_minor')->default(0)->after('returned_minor');
        });
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->unsignedBigInteger('discount_recovered_minor')->default(0)->after('total_minor');
            $table->json('discount_snapshot')->nullable()->after('discount_recovered_minor');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('sale_invoices')->where('discount_recovered_minor', '>', 0)->exists()
            || DB::table('sale_returns')->where('discount_recovered_minor', '>', 0)->orWhereNotNull('discount_snapshot')->exists()) {
            throw new RuntimeException('Cannot remove conditional-discount return tracking while dependent sales data exists.');
        }

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropColumn(['discount_recovered_minor', 'discount_snapshot']);
        });
        Schema::table('sale_invoices', function (Blueprint $table): void {
            $table->dropColumn('discount_recovered_minor');
        });
    }
};
