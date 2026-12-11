<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something on the live boards changed" — pushed over the WebSocket to every
 * staff screen of one restaurant, so the kitchen, bar and orders board react at
 * once instead of on their next poll.
 *
 * Deliberately a bare signal: the boards refetch through the normal API, which
 * already handles translations, prep stations and permissions. No order data
 * travels over the socket.
 *
 * Sent now rather than queued: the queue worker sleeps between jobs, and the
 * whole point is to skip that wait.
 */
class RestaurantActivity implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const ORDERS = 'orders';

    public const SERVICE_CALLS = 'service-calls';

    public function __construct(
        public int $restaurantId,
        public string $type = self::ORDERS,
    ) {}

    public static function channelName(int $restaurantId): string
    {
        return "restaurant.{$restaurantId}";
    }

    /**
     * Tell the restaurant's boards. A broadcast that fails (Reverb restarting,
     * misconfigured) must never fail the request that changed the order:
     * the boards' fallback poll still picks the change up.
     */
    public static function notify(int $restaurantId, string $type = self::ORDERS): void
    {
        try {
            event(new self($restaurantId, $type));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelName($this->restaurantId))];
    }

    public function broadcastAs(): string
    {
        return 'activity';
    }

    public function broadcastWith(): array
    {
        return ['type' => $this->type];
    }
}
