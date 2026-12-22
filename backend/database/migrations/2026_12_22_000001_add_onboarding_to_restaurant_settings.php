<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Getting-started checklist state the data can't show on its own:
     * {qr_printed_at, dismissed_at}. Restaurants that already take orders
     * are past onboarding, so they never see the checklist.
     */
    public function up(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->json('onboarding')->nullable()->after('menu_theme');
        });

        $now = now()->toIso8601String();
        $busy = DB::table('orders')->distinct()->pluck('restaurant_id');

        DB::table('restaurant_settings')
            ->whereIn('restaurant_id', $busy)
            ->update(['onboarding' => json_encode(['dismissed_at' => $now])]);
    }

    public function down(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->dropColumn('onboarding');
        });
    }
};
