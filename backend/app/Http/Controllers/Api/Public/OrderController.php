<?php

namespace App\Http\Controllers\Api\Public;

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\PrepStation;
use App\Enums\TableStatus;
use App\Events\RestaurantActivity;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Concerns\ResolvesDiningSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\PlaceOrderRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\TableQrCode;
use App\Services\Stock\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    use ResolvesDiningSession;

    /**
     * Place a guest order for a scanned table.
     *
     * The QR token identifies the table + restaurant, so no auth is needed.
     * Line prices/names are snapshotted from the current products and totals
     * are computed server-side from the restaurant's tax/service settings.
     */
    public function store(PlaceOrderRequest $request, TableQrCode $tableQrCode, StockService $stock): JsonResponse
    {
        $table = $tableQrCode->table()->with('restaurant.settings')->firstOrFail();
        $restaurant = $table->restaurant;
        $settings = $restaurant->settings;

        abort_unless($restaurant->is_active, 404);
        abort_if(
            $settings && ! $settings->allow_guest_orders,
            422,
            'This restaurant is not accepting online orders right now.',
        );

        // Outside opening hours the kitchen isn't there to see the order. Only
        // enforced once the owner has set hours (no hours = no schedule yet).
        abort_if(
            $restaurant->businessHours()->exists() && ! $restaurant->isOpen(),
            422,
            'The restaurant is closed right now, so it cannot take orders.',
        );

        // Orders must belong to the open dining session started by scanning the
        // QR. Rejects orders once the bill is settled (session closed).
        $session = $this->requireOpenSession($table, $request->validated('session_token'));

        // Only products the guest can see on the menu: this restaurant's, in a
        // visible category of an active menu (hidden ones stay unorderable even
        // if someone sends their id).
        $requested = collect($request->validated('items'));
        $products = Product::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereHas('category', fn ($q) => $q
                ->where('is_active', true)
                ->whereHas('menu', fn ($m) => $m->where('is_active', true)))
            ->whereIn('id', $requested->pluck('product_id'))
            ->with('category')
            ->get()
            ->keyBy('id');

        $lines = $requested->map(function (array $item) use ($products) {
            $product = $products->get($item['product_id']);

            abort_if($product === null, 422, 'One of the selected items is unavailable.');
            abort_unless($product->isOrderable(), 422, "\"{$product->name}\" is currently sold out.");

            $quantity = (int) $item['quantity'];
            $unitPrice = (float) $product->price;
            $station = $product->effectivePrepStation();

            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => round($unitPrice * $quantity, 2),
                'notes' => $item['notes'] ?? null,
                'prep_station' => $station,
                // Nothing to prepare (a bottle of water): ready for the waiter
                // straight away. The order's own status is left alone, so a
                // restaurant that accepts orders by hand still does.
                'status' => $station === PrepStation::Ready
                    ? OrderItemStatus::Ready
                    : OrderItemStatus::Pending,
            ];
        });

        $subtotal = round((float) $lines->sum('total_price'), 2);
        $tax = round($subtotal * ((float) ($settings?->tax_percentage ?? 0)) / 100, 2);
        $serviceCharge = round($subtotal * ((float) ($settings?->service_charge ?? 0)) / 100, 2);
        $total = round($subtotal + $tax + $serviceCharge, 2);

        $lowStock = collect();

        $order = DB::transaction(function () use (
            $request, $restaurant, $table, $session, $lines, $subtotal, $tax, $serviceCharge, $total, $settings, $stock, &$lowStock
        ) {
            // Take the portions first: if another guest got the last one, this
            // aborts and the whole order rolls back.
            $lowStock = $stock->deduct($restaurant, $lines);

            $order = Order::create([
                'restaurant_id' => $restaurant->id,
                'restaurant_table_id' => $table->id,
                'dining_session_id' => $session->id,
                'customer_name' => $request->validated('customer_name'),
                'customer_phone' => $request->validated('customer_phone'),
                'notes' => $request->validated('notes'),
                'subtotal' => $subtotal,
                'tax' => $tax,
                'service_charge' => $serviceCharge,
                'total' => $total,
                'status' => $settings?->auto_accept_orders
                    ? OrderStatus::Accepted
                    : OrderStatus::Pending,
                'ordered_at' => now(),
            ]);

            $order->items()->createMany($lines->all());

            // The table is now in use.
            if ($table->status !== TableStatus::Occupied) {
                $table->update(['status' => TableStatus::Occupied]);
            }

            return $order;
        });

        // The kitchen and the orders board see it now, not on their next poll.
        RestaurantActivity::notify($restaurant->id);

        // After commit, so a mail hiccup can never cost the guest their order.
        try {
            $stock->notifyLow($restaurant, $lowStock);
        } catch (\Throwable $e) {
            report($e);
        }

        return ApiResponse::created([
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'total' => (float) $order->total,
        ], 'Your order has been sent to the kitchen.');
    }
}
