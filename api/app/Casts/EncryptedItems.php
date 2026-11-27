<?php

namespace App\Casts;

use App\Support\ItemList;
use App\Support\LedgerCipher;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use JsonException;
use UnexpectedValueException;

/** @implements CastsAttributes<list<array{name: string, quantity: int, unit_amount: int, amount: int}>, list<array<string, mixed>>|null> */
final class EncryptedItems implements CastsAttributes, ComparesCastableAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array{name: string, quantity: int, unit_amount: int, amount: int}>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        return $this->items($value);
    }

    /**
     * An empty list (or null) is saved as null, so "no items" never becomes ciphertext.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === []) {
            return null;
        }

        return LedgerCipher::encrypt(json_encode($this->storable($value), JSON_THROW_ON_ERROR));
    }

    // Every save re-runs set() with a fresh IV, so comparing ciphertext would mark an
    // unchanged list dirty and rewrite it.
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return $this->items($firstValue) === $this->items($secondValue);
    }

    /**
     * The same bar get() holds: a write it would refuse must fail here, not 500 the list
     * later. Stored with `amount` (the line total) so the release before quantities, which
     * reads only `name` and `amount`, can still read it during a deploy or a rollback.
     *
     * @return list<array{name: string, quantity: int, unit_amount: int, amount: int}>
     */
    private function storable(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new UnexpectedValueException('Items must be a list.');
        }

        return ItemList::normalize($value);
    }

    /** @return list<array{name: string, quantity: int, unit_amount: int, amount: int}> */
    private function items(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        try {
            $decoded = json_decode(LedgerCipher::decrypt((string) $value), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedValueException('The stored items are not valid JSON.', 0, $e);
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new UnexpectedValueException('The stored items are not a list.');
        }

        try {
            return ItemList::normalize($decoded);
        } catch (UnexpectedValueException $e) {
            throw new UnexpectedValueException('A stored item is not a name and a price.', 0, $e);
        }
    }
}
