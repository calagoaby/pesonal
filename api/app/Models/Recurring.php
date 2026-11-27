<?php

namespace App\Models;

use App\Casts\EncryptedItems;
use App\Casts\EncryptedText;
use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToUser;
use App\Support\Money;
use Database\Factories\RecurringFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The 'date:Y-m-d' casts return Carbon instances; Larastan reads a formatted cast
 * as a string without these hints, so the Resource's ->format() calls trip it.
 * user_id is added in a foreach over table names, which Larastan's migration reader
 * can't follow.
 *
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property Money $amount
 * @property int $user_id
 * @property list<array{name: string, quantity: int, unit_amount: int, amount: int}> $items
 */
#[Fillable(['amount', 'note', 'items', 'day_of_month', 'start_date', 'end_date', 'active', 'category_id'])]
class Recurring extends Model
{
    use BelongsToUser;

    /** @use HasFactory<RecurringFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'recurring';

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class, // centavos, bound to the Money VO, stored encrypted
            'note' => EncryptedText::class,
            'items' => EncryptedItems::class, // list of {name, quantity, unit_amount, amount = the line total}, centavos, stored encrypted; null when empty
            'day_of_month' => 'integer',
            // Format pins the stored string to YYYY-MM-DD — materialization compares these
            // as strings, and a bare 'date' cast would write a time component.
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            // must serialize as JSON true/false, not 1/0 — the frontend type is boolean.
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
