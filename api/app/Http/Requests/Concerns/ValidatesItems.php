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
    /** @return array<string, mixed> */
    protected function itemsRules(): array
    {
        return [
            'items' => ['sometimes', 'array', 'max:20'],
            'items.*' => ['array'],
            'items.*.name' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['sometimes', $this->quantityRule()],
            'items.*.unit_amount' => ['required_without:items.*.amount', $this->centavosRule()],
            // The old {name, amount} shape still means quantity 1. Beside unit_amount, a sent
            // amount is dropped unchecked: the line total is always computed (ItemList).
            'items.*.amount' => ['exclude_with:items.*.unit_amount', 'required_without:items.*.unit_amount', $this->centavosRule()],
        ];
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
