<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Dashboard;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Concerns\ResolvesRestaurant;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use App\Services\Onboarding\SampleMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The getting-started checklist on the dashboard overview. Steps tick
 * themselves off from the restaurant's data; only "QR codes printed" and
 * "hide the checklist" are recorded explicitly.
 */
class OnboardingController extends Controller
{
    use ResolvesRestaurant;

    private const MARKS = ['qr_printed' => 'qr_printed_at', 'dismissed' => 'dismissed_at'];

    public function show(Request $request): JsonResponse
    {
        $restaurant = $this->currentRestaurant($request);

        return ApiResponse::success($this->state($restaurant, $this->settingsFor($restaurant)));
    }

    /**
     * Record a step the data can't show: the QR codes were downloaded or
     * printed, or the owner hid the checklist.
     */
    public function mark(Request $request, string $step): JsonResponse
    {
        abort_unless(isset(self::MARKS[$step]), 404);

        $restaurant = $this->currentRestaurant($request);
        $settings = $this->settingsFor($restaurant);

        $onboarding = $settings->onboarding ?? [];
        $onboarding[self::MARKS[$step]] ??= now()->toIso8601String();
        $settings->update(['onboarding' => $onboarding]);

        return ApiResponse::success($this->state($restaurant, $settings));
    }

    /**
     * Fill the menu with example categories and dishes to try things out.
     */
    public function addSampleMenu(Request $request, SampleMenu $sample): JsonResponse
    {
        $restaurant = $this->currentRestaurant($request);
        $settings = $this->settingsFor($restaurant);

        if ($sample->exists($settings)) {
            return ApiResponse::error('The example menu is already in your menu.', [], 409);
        }

        $sample->add($restaurant, $settings);

        return ApiResponse::success($this->state($restaurant, $settings->refresh()), 'Example menu added.', 201);
    }

    /**
     * Remove exactly the example categories and dishes, nothing the owner made.
     */
    public function removeSampleMenu(Request $request, SampleMenu $sample): JsonResponse
    {
        $restaurant = $this->currentRestaurant($request);
        $settings = $this->settingsFor($restaurant);

        $sample->remove($restaurant, $settings);

        return ApiResponse::success($this->state($restaurant, $settings->refresh()), 'Example menu removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Restaurant $restaurant, RestaurantSettings $settings): array
    {
        $onboarding = $settings->onboarding ?? [];

        $hasOrder = $restaurant->orders()->exists();
        $firstTable = $restaurant->tables()->with('qrCode')->orderBy('id')->first();

        $steps = [
            'menu' => $restaurant->products()->where('is_available', true)->exists(),
            'tables' => $firstTable !== null,
            // Anyone with an order has clearly got QR codes on the tables.
            'qr' => $hasOrder || isset($onboarding['qr_printed_at']),
            'order' => $hasOrder,
        ];

        return [
            'steps' => $steps,
            'completed' => count(array_filter($steps)),
            'total' => count($steps),
            'dismissed' => isset($onboarding['dismissed_at']),
            // Where "place a test order" sends the owner: their first table's menu.
            'test_table_token' => $firstTable?->qrCode?->token,
            'has_sample_menu' => ! empty($onboarding['sample_category_ids'] ?? []),
        ];
    }

    private function settingsFor(Restaurant $restaurant): RestaurantSettings
    {
        return $restaurant->settings()->firstOrCreate(['restaurant_id' => $restaurant->id]);
    }
}
