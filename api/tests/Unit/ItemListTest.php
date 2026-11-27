<?php

namespace Tests\Unit;

use App\Support\ItemList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class ItemListTest extends TestCase
{
    public function test_old_shape_reads_as_quantity_one(): void
    {
        $this->assertSame(
            [['name' => 'Rice', 'quantity' => 1, 'unit_amount' => 4500, 'amount' => 4500]],
            ItemList::normalize([['name' => 'Rice', 'amount' => 4500]]),
        );
    }

    public function test_new_shape_computes_the_line_total(): void
    {
        $this->assertSame(
            [['name' => 'Water', 'quantity' => 3, 'unit_amount' => 3000, 'amount' => 9000]],
            ItemList::normalize([['name' => 'Water', 'quantity' => 3, 'unit_amount' => 3000]]),
        );
    }

    public function test_a_sent_amount_is_ignored_when_unit_amount_is_present(): void
    {
        $this->assertSame(
            9000,
            ItemList::normalize([['name' => 'Water', 'quantity' => 3, 'unit_amount' => 3000, 'amount' => 1]])[0]['amount'],
        );
    }

    public function test_missing_quantity_defaults_to_one(): void
    {
        $this->assertSame(
            [['name' => 'Water', 'quantity' => 1, 'unit_amount' => 3000, 'amount' => 3000]],
            ItemList::normalize([['name' => 'Water', 'unit_amount' => 3000]]),
        );
    }

    public function test_extra_keys_are_dropped(): void
    {
        $this->assertSame(
            [['name' => 'Water', 'quantity' => 2, 'unit_amount' => 100, 'amount' => 200]],
            ItemList::normalize([['extra' => 'x', 'unit_amount' => 100, 'name' => 'Water', 'quantity' => 2]]),
        );
    }

    /** @return array<string, array{mixed}> */
    public static function unreadable(): array
    {
        return [
            'not an array' => ['rice'],
            'name not a string' => [['name' => 1, 'amount' => 1]],
            'no price at all' => [['name' => 'a']],
            'quantity a string' => [['name' => 'a', 'unit_amount' => 1, 'quantity' => '3']],
            'unit_amount a string' => [['name' => 'a', 'unit_amount' => '1']],
            'old amount a string' => [['name' => 'a', 'amount' => '1']],
        ];
    }

    #[DataProvider('unreadable')]
    public function test_unreadable_elements_throw(mixed $item): void
    {
        $this->expectException(UnexpectedValueException::class);

        ItemList::normalize([$item]);
    }

    public function test_total_sums_line_totals(): void
    {
        $this->assertSame(13500, ItemList::total([
            ['name' => 'Water', 'quantity' => 3, 'unit_amount' => 3000],
            ['name' => 'Rice', 'amount' => 4500],
        ]));
    }
}
