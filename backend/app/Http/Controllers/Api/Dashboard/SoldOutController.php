<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Dashboard;

use App\Enums\PrepStation;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Concerns\ResolvesRestaurant;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Stock\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Sold out today": whoever runs out of a dish (the kitchen, the bar) takes it
 * off the menu for the rest of the day, without access to menu management.
 */
class SoldOutController extends Controller
{
    use ResolvesRestaurant;

    /**
     * The dishes a board can mark. Ones the owner switched off are left out:
     * they are not on sale, and bringing them back is the owner's call.
     */
    public function index(Request $request): JsonResponse
    {
        $board = $request->validate(['board' => ['required', Rule::in(['kitchen', 'bar'])]])['board'];
        $stations = $board === 'kitchen' ? [PrepStation::Kitchen] : [PrepStation::Bar, PrepStation::Ready];

        $products = $this->currentRestaurant($request)->products()
            ->where('is_available', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with('category.preset')
            ->get()
            ->filter(fn (Product $p) => in_array($p->effectivePrepStation(), $stations, true))
            ->sortBy([
                fn (Product $a, Product $b) => $a->category->sort_order <=> $b->category->sort_order,
                fn (Product $a, Product $b) => $a->category_id <=> $b->category_id,
                fn (Product $a, Product $b) => $a->sort_order <=> $b->sort_order,
                fn (Product $a, Product $b) => $a->name <=> $b->name,
            ]);

        return ApiResponse::success($products->map(fn (Product $p) => $this->row($p))->values());
    }

    public function update(Request $request, Product $product, StockService $stock): JsonResponse
    {
        $restaurant = $this->currentRestaurant($request);
        $this->guardTenant($restaurant, $product);

        $soldOut = $request->validate(['sold_out' => ['required', 'boolean']])['sold_out'];

        $product->update([
            'sold_out_until' => $soldOut ? $stock->nextBusinessDay($restaurant) : null,
        ]);

        return ApiResponse::success($this->row($product), 'Menu updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->translated('name'),
            'category_id' => $product->category_id,
            'category' => $product->category?->translated('name'),
            'sold_out_today' => $product->isSoldOutToday(),
        ];
    }
}
