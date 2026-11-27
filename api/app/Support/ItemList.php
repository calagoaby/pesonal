<?php

namespace App\Support;

use UnexpectedValueException;

/**
 * Turns every item shape the app has ever used into the one it uses now:
 * `{name, quantity, unit_amount, amount}`, where `amount` is the line total.
 * An old `{name, amount}` item reads as quantity 1.
 */
final class ItemList
{
    /**
     * When `unit_amount` is there, a given `amount` is ignored and recomputed:
     * nothing else may decide what a line cost.
     *
     * @param  array<mixed>  $items
     * @return list<array{name: string, quantity: int, unit_amount: int, amount: int}>
     *
     * @throws UnexpectedValueException for an element that is not a readable item
     */
    public static function normalize(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null)) {
                throw new UnexpectedValueException('An item must be a name and a price.');
            }

            $quantity = $item['quantity'] ?? 1;
            $unit_amount = array_key_exists('unit_amount', $item) ? $item['unit_amount'] : ($item['amount'] ?? null);

            if (! is_int($quantity) || ! is_int($unit_amount)) {
                throw new UnexpectedValueException('An item must be a name and a price.');
            }

            $normalized[] = [
                'name' => $item['name'],
                'quantity' => $quantity,
                'unit_amount' => $unit_amount,
                'amount' => $quantity * $unit_amount,
            ];
        }

        return $normalized;
    }

    /** @param  array<mixed>  $items */
    public static function total(array $items): int
    {
        return array_sum(array_column(self::normalize($items), 'amount'));
    }
}
