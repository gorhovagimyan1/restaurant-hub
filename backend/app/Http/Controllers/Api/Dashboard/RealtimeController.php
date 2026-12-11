<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Dashboard;

use App\Events\RestaurantActivity;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Concerns\ResolvesRestaurant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RealtimeController extends Controller
{
    use ResolvesRestaurant;

    /**
     * How the live boards should connect to the WebSocket server, read at run
     * time so the SPA build doesn't need the Reverb key baked in.
     *
     * The client connects back to the page's own origin (Caddy proxies /app to
     * Reverb), so only the public app key and the channel are handed out.
     * When broadcasting isn't on, `enabled` is false and the boards keep their
     * fast poll.
     */
    public function show(Request $request): JsonResponse
    {
        $restaurant = $this->currentRestaurant($request);
        $enabled = config('broadcasting.default') === 'reverb'
            && filled(config('broadcasting.connections.reverb.key'));

        return ApiResponse::success([
            'enabled' => $enabled,
            'key' => $enabled ? config('broadcasting.connections.reverb.key') : null,
            'channel' => RestaurantActivity::channelName($restaurant->id),
        ], 'Realtime settings retrieved.');
    }
}
