<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an order item is prepared, which decides the board it shows on.
 *
 * - Kitchen: cooked (food, desserts) — Kitchen Board.
 * - Bar: made by the bar or waiters (cocktails, coffee, fresh juice) — Bar Board.
 * - Ready: nothing to prepare (bottled drinks, a shot) — starts as ready, so
 *   the waiter only has to bring it.
 *
 * Whatever is ready, from any station, shows on the Waiter Board.
 */
enum PrepStation: string
{
    case Kitchen = 'kitchen';
    case Bar = 'bar';
    case Ready = 'ready';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The stations a staff board's action covers. The Waiter Board only
     * delivers, but from every station. (The Bar Board could too until
     * 2026-12-28; still accepted for screens left open since then.)
     *
     * @return array<int, self>
     */
    public static function forBoard(string $board, OrderStatus $action): array
    {
        return match ($board) {
            'kitchen' => [self::Kitchen],
            'bar' => $action === OrderStatus::Served ? self::cases() : [self::Bar, self::Ready],
            'waiter' => $action === OrderStatus::Served ? self::cases() : [],
            default => [],
        };
    }
}
