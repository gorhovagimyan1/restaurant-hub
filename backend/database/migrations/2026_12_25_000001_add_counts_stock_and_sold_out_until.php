<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Portions are only counted in categories where that makes sense (bottles,
 * cakes), and any dish can be marked sold out for the rest of the day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('counts_stock')->default(false)->after('is_alcoholic');
        });

        Schema::table('products', function (Blueprint $table) {
            // Hidden from ordering until this moment (the next business day),
            // then back by itself. null = not sold out.
            $table->timestamp('sold_out_until')->nullable()->after('is_available');
        });

        // On for items with nothing to prepare, and wherever an owner already
        // counts something, so no existing number disappears.
        DB::table('categories')
            ->where('prep_station', 'ready')
            ->orWhereIn('id', DB::table('products')
                ->select('category_id')
                ->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNotNull('stock_quantity')->orWhereNotNull('daily_stock')))
            ->update(['counts_stock' => true]);
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('sold_out_until'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('counts_stock'));
    }
};
