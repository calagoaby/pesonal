import type { Ref } from 'vue'
import type { ItemRow } from '~/utils/items'

/** The API's cap: a receipt-sized list. */
const MAX_ITEMS = 20

// The server's price message talks about centavos; these read better beside a row.
const ROW_MESSAGES = {
    name: 'This item needs a name, 40 characters at most.',
    amount: 'This price has to be more than ₱0.00.',
    unit_amount: 'This price has to be more than ₱0.00.',
    quantity: 'The quantity has to be a whole number from 1 to 999.'
}

/**
 * The Items section of a form: the rows, the one keypad that prices them, and every
 * message the section shows. Knows nothing about expenses — the standing-order form
 * uses it too — so `total` and `errors` come in as getters.
 */
export function useItems(items: Ref<ItemRow[]>, total: () => number, errors: () => Record<string, string[]>) {
    /** States */
    const root = useTemplateRef<HTMLElement>('root')
    const is_keypad_open = ref(false)
    /** The row the keypad is pricing. */
    const editing_key = ref<number | null>(null)
    /** The row whose name input has focus. */
    const focused_key = ref<number | null>(null)

    /** Computed */
    const items_total = computed(() => itemsTotal(items.value))
    // A zero total just means the amount isn't typed yet; Save is already blocked then.
    const is_over = computed(() => total() > 0 && items_total.value > total())
    const can_add = computed(() => items.value.length < MAX_ITEMS)
    const counter = computed(() => `${formatAmountWithCurrency(items_total.value)} of ${formatAmountWithCurrency(total())}`)

    const over_message = computed(() => {
        const excess = formatAmountWithCurrency(items_total.value - total())

        return `The items add up to ${excess} more than the total. Raise the total or trim an item.`
    })

    // The keypad edits the price of one of whichever row opened it, through this one binding.
    const editing_amount = computed({
        get: () => items.value.find(row => row.key === editing_key.value)?.unit_amount ?? 0,
        set: (unit_amount: number) => {
            if (editing_key.value !== null) {
                updateRow(editing_key.value, { unit_amount })
            }
        }
    })

    // Running sum in entry order: the rows that carry the list past the total turn red.
    const past_total_keys = computed(() => {
        const keys = new Set<number>()
        let sum = 0

        for (const row of items.value) {
            sum += lineTotal(row)

            if (total() > 0 && sum > total() && lineTotal(row) > 0) {
                keys.add(row.key)
            }
        }

        return keys
    })

    // The server numbers `items.N.*` errors by the payload it got, which had the blank
    // rows dropped, so N counts the non-blank rows only.
    const row_errors = computed(() => {
        const sent = items.value.filter(row => !isBlankItem(row))
        const messages = new Map<number, string>()

        for (const field of Object.keys(errors())) {
            const match = /^items\.(\d+)\.(name|amount|unit_amount|quantity)$/.exec(field)
            const row = match ? sent[Number(match[1])] : undefined

            if (!match || !row || messages.has(row.key)) {
                continue
            }

            messages.set(row.key, ROW_MESSAGES[match[2] as keyof typeof ROW_MESSAGES])
        }

        return messages
    })

    const list_error = computed(() => errors().items?.[0] ?? '')
    // The row being typed into: its half-filled state is normal until the person moves on.
    // Display only — the forms' own `can_save` still blocks on every half-filled row.
    const active_key = computed(() => is_keypad_open.value ? editing_key.value : focused_key.value)
    const show_half_item = computed(() => hasHalfItem(items.value.filter(row => row.key !== active_key.value)))


    /** Functions */
    function updateRow(key: number, change: Partial<ItemRow>) {
        items.value = items.value.map(row => row.key === key ? { ...row, ...change } : row)
    }

    function handleNameInput(key: number, event: Event) {
        updateRow(key, { name: (event.target as HTMLInputElement).value })
    }

    function handleNameFocus(key: number) {
        focused_key.value = key
    }

    function handleNameBlur(key: number) {
        if (focused_key.value === key) {
            focused_key.value = null
        }
    }

    function openPrice(key: number) {
        editing_key.value = key
        is_keypad_open.value = true
    }

    async function addItem() {
        if (!can_add.value) {
            return
        }

        const row = blankItemRow(items.value)
        items.value = [...items.value, row]

        // A new row is for typing into, so the cursor goes straight to its name.
        await nextTick()
        root.value?.querySelector<HTMLInputElement>(`[data-item-key="${row.key}"]`)?.focus()
    }

    function canDecrease(row: ItemRow) {
        return row.quantity > 1
    }

    function canIncrease(row: ItemRow) {
        return row.quantity < MAX_QUANTITY
    }

    function clampQuantity(quantity: number) {
        return Math.min(Math.max(quantity, 1), MAX_QUANTITY)
    }

    function stepQuantity(key: number, delta: 1 | -1) {
        const row = items.value.find(item => item.key === key)

        if (row) {
            updateRow(key, { quantity: clampQuantity(row.quantity + delta) })
        }
    }

    // Digits only, kept as typed; an emptied field is a passing 0 that the blur puts back to 1.
    function handleQuantityInput(key: number, event: Event) {
        const input = event.target as HTMLInputElement
        const digits = input.value.replace(/\D/g, '').slice(0, 4)

        input.value = digits
        updateRow(key, { quantity: Number(digits) })
    }

    function handleQuantityBlur(key: number) {
        const row = items.value.find(item => item.key === key)

        if (row) {
            updateRow(key, { quantity: clampQuantity(row.quantity) })
        }
    }

    function removeItem(key: number) {
        items.value = items.value.filter(row => row.key !== key)
    }

    /** Which half of a half-filled row is missing, to mark it. */
    function missingPart(row: ItemRow): 'name' | 'price' | null {
        if (row.key === active_key.value || !isHalfItem(row)) {
            return null
        }

        return row.unit_amount === 0 ? 'price' : 'name'
    }


    return {
        is_keypad_open,
        editing_amount,
        is_over,
        can_add,
        counter,
        over_message,
        past_total_keys,
        row_errors,
        list_error,
        show_half_item,

        handleNameInput,
        handleNameFocus,
        handleNameBlur,
        openPrice,
        addItem,
        removeItem,
        missingPart,
        canDecrease,
        canIncrease,
        stepQuantity,
        handleQuantityInput,
        handleQuantityBlur
    }
}