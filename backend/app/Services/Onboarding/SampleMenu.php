<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\PrepStation;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use Illuminate\Support\Facades\DB;

/**
 * "Start with an example menu": six categories and twelve dishes, in English,
 * Russian and Armenian, with photos and prices in the restaurant's currency,
 * so a new owner sees how the menu, ordering and boards work right away.
 *
 * The example categories are remembered (restaurant_settings.onboarding
 * .sample_category_ids) so remove() takes out exactly those and nothing the
 * owner made. Removal is a soft delete, so past orders keep their dishes.
 */
class SampleMenu
{
    private const DATA = 'data/sample-menu.json';

    /**
     * Rough value of 1 unit of each currency in AMD, the currency the prices
     * are written in. Close enough for example prices; owners edit them.
     */
    private const AMD_PER_UNIT = [
        'AMD' => 1, 'USD' => 390, 'EUR' => 420, 'GBP' => 500, 'RUB' => 4.3,
        'GEL' => 145, 'UAH' => 9.5, 'KZT' => 0.8, 'AED' => 106, 'TRY' => 11,
    ];

    public function exists(RestaurantSettings $settings): bool
    {
        return ! empty($settings->onboarding['sample_category_ids'] ?? []);
    }

    /**
     * @return int number of dishes added
     */
    public function add(Restaurant $restaurant, RestaurantSettings $settings): int
    {
        if ($this->exists($settings)) {
            return 0;
        }

        $data = json_decode((string) file_get_contents(resource_path(self::DATA)), true, flags: JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($restaurant, $settings, $data) {
            $menu = $this->mainMenu($restaurant);
            $after = (int) $menu->categories()->max('sort_order');

            $categoryIds = [];
            $dishes = 0;

            foreach ($data as $i => $item) {
                $station = $item['bar'] ? PrepStation::Bar : PrepStation::Kitchen;

                $category = Category::create([
                    'menu_id' => $menu->id,
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'image' => $this->photo($item['image']),
                    'prep_station' => $station->value,
                    'is_active' => true,
                    'sort_order' => $after + $i + 1,
                ]);
                $category->translations = $item['translations'];
                $category->saveQuietly();
                $categoryIds[] = $category->id;

                foreach ($item['products'] as $j => $dish) {
                    $product = Product::create([
                        'category_id' => $category->id,
                        'name' => $dish['name'],
                        'description' => $dish['description'],
                        'ingredients' => $dish['ingredients'],
                        'price' => $this->price($dish['price'], $restaurant->currency),
                        'preparation_time' => $dish['prep'],
                        'is_available' => true,
                        'sort_order' => $j,
                    ]);
                    $product->translations = $dish['translations'];
                    $product->saveQuietly();

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image' => $this->photo($dish['image']),
                        'is_primary' => true,
                    ]);
                    $dishes++;
                }
            }

            $settings->update(['onboarding' => array_merge($settings->onboarding ?? [], [
                'sample_category_ids' => $categoryIds,
            ])]);

            return $dishes;
        });
    }

    /**
     * Take the example categories and their dishes out again. Anything the
     * owner renamed or added inside them goes too: they are the example's.
     */
    public function remove(Restaurant $restaurant, RestaurantSettings $settings): void
    {
        $ids = $settings->onboarding['sample_category_ids'] ?? [];

        DB::transaction(function () use ($restaurant, $settings, $ids) {
            $categories = $restaurant->categories()->whereIn('categories.id', $ids)->get();
            foreach ($categories as $category) {
                $category->products()->each(fn (Product $p) => $p->delete());
                $category->delete();
            }

            $onboarding = $settings->onboarding ?? [];
            unset($onboarding['sample_category_ids']);
            $settings->update(['onboarding' => $onboarding]);
        });
    }

    private function mainMenu(Restaurant $restaurant): Menu
    {
        // The same menu the menu manager edits (see CategoryController).
        return $restaurant->menus()->orderBy('sort_order')->first()
            ?? $restaurant->menus()->create(['name' => 'Main Menu', 'is_active' => true, 'sort_order' => 0]);
    }

    private function price(int $amd, ?string $currency): float
    {
        $rate = self::AMD_PER_UNIT[strtoupper((string) $currency)] ?? self::AMD_PER_UNIT['USD'];
        $value = $amd / $rate;

        // Menu-looking prices: whole hundreds in AMD-like currencies, whole
        // tens in RUB-like ones, x.50 steps in dollar-like ones.
        return match (true) {
            $value >= 1000 => round($value / 100) * 100,
            $value >= 100 => round($value / 10) * 10,
            default => max(0.5, round($value * 2) / 2),
        };
    }

    private function photo(string $id): string
    {
        return "https://images.unsplash.com/photo-{$id}?auto=format&fit=crop&w=800&h=600&q=70";
    }
}
