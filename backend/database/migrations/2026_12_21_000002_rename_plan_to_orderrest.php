<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The product is now called OrderRest. The plan seeder only runs on an empty
 * database, so rename the existing plan here; a name changed in the admin
 * area is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')->where('slug', 'standard')->where('name', 'Restaurant Hub')->update(['name' => 'OrderRest']);
    }

    public function down(): void
    {
        DB::table('plans')->where('slug', 'standard')->where('name', 'OrderRest')->update(['name' => 'Restaurant Hub']);
    }
};
