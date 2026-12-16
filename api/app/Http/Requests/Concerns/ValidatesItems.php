<?php

namespace App\Http\Requests\Concerns;

use App\Support\ItemList;
use Closure;
use Illuminate\Contracts\Validation\Validator;

/**
 * Shared by the four expense and standing-order write requests. Needs centavosRule()
 * from ApiFormRequest.
 */
trait ValidatesItems
{
    /** centavos */
    private const MAX_ITEM_PRICE = 99_999_999;

    /** @return array<string, mixed> */
    protected function itemsRules(): array
    {
        return [
            'items' => ['sometimes', 'array', 'max:20'],
            'items.*' => ['array'],
            'items.*.name' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['sometimes', $this->quantityRule()],
            // A quantity needs a price of one: beside the old shape's amount (a line total)
            // it would multiply that total instead of meaning quantity 1.
            'items.*.unit_amount' => ['required_without:items.*.amount', 'required_with:items.*.quantity', $this->centavosRule(), $this->itemPriceCapRule()],
            // The old {name, amount} shape still means quantity 1. Beside unit_amount, a sent
            // amount is dropped unchecked: the line total is always computed (ItemList).
            'items.*.amount' => ['exclude_with:items.*.unit_amount', 'required_without:items.*.unit_amount', $this->centavosRule(), $this->itemPriceCapRule()],
        ];
    }

    // The keypad's cap. It keeps 999 × the price inside PHP's int: past it the line total
    // turns into a float and the sum check crashes.
    private function itemPriceCapRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_int($value) && $value > self::MAX_ITEM_PRICE) {
                $fail('An item price can be ₱999,999.99 at most.');
            }
        };
    }

    private function quantityRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) || $value < 1 || $value > 999) {
                $fail('The quantity must be a whole number from 1 to 999.');
            }
        };
    }

    /**
     * The sum is checked against the amount the record will end up with: what was
     * sent, else what is stored. A request sending neither amount nor items is never
     * refused over items, and an input that already failed validation is left alone.
     *
     * @param  list<array{name: string, quantity: int, unit_amount: int, amount: int}>  $storedItems
     */
    protected function itemsFitAmount(Validator $validator, ?int $storedAmount, array $storedItems): void
    {
        if (! $this->has('amount') && ! $this->has('items')) {
            return;
        }

        foreach ($validator->errors()->keys() as $key) {
            if ($key === 'amount' || $key === 'items' || str_starts_with($key, 'items.')) {
                return;
            }
        }

        $amount = $this->has('amount') ? $this->input('amount') : $storedAmount;
        $items = $this->has('items') ? $this->input('items') : $storedItems;

        if ($amount !== null && ItemList::total($items) > $amount) {
            $validator->errors()->add('items', 'The items add up to more than the amount.');
        }
    }
}
