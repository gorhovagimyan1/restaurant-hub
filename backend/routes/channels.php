<?php

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * A restaurant's live-board channel (see App\Events\RestaurantActivity): only
 * its own staff, and only those who may see orders at all — the same gate as
 * GET /api/dashboard/orders.
 */
Broadcast::channel('restaurant.{restaurantId}', function (User $user, int $restaurantId) {
    return $user->is_active
        && $user->can(Permission::ViewOrders->value)
        && $user->currentRestaurant()?->id === $restaurantId;
});
