import type { ExpenseItem } from '#shared/types/Expense'

// Shared by every form with an Items section (expenses, standing orders). A row is an
// item still being typed, so it can be blank or half-filled; the payload never is.

/** The API's cap on one item's quantity. */
export const MAX_QUANTITY = 999

/** `key` is only for `v-for`: names repeat (two iced teas), so neither name nor index is stable. */
export interface ItemRow {
    key: number
    name: string
    quantity: number
    /** centavos, the price of one */
    unit_amount: number
}

// An emptied quantity field holds 0 until its blur puts back 1, and a tap on Save may
// not blur it first (iOS), so 0 counts and is sent as 1.
function sentQuantity(row: ItemRow) {
    return Math.max(row.quantity, 1)
}

export function lineTotal(row: ItemRow) {
    return sentQuantity(row) * row.unit_amount
}

// Keys count from 0 per form, not from a module-level counter: the server render and the
// browser would each run their own counter and disagree.
// The fallbacks read an item from an API older than quantities ({name, amount}), e.g.
// when the web deploy lands first.
export function toItemRows(items: ExpenseItem[]): ItemRow[] {
    return items.map((item, index) => ({
        key: index,
        name: item.name,
        quantity: item.quantity ?? 1,
        unit_amount: item.unit_amount ?? item.amount
    }))
}

export function blankItemRow(rows: ItemRow[]): ItemRow {
    const key = rows.reduce((highest, row) => Math.max(highest, row.key), -1) + 1

    return { key, name: '', quantity: 1, unit_amount: 0 }
}

// Quantity is ignored: a bumped stepper on an empty row is still an empty row.
export function isBlankItem(row: ItemRow) {
    return row.name.trim() === '' && row.unit_amount === 0
}

/** A name without a price or a price without a name — the server refuses either. */
export function isHalfItem(row: ItemRow) {
    return (row.name.trim() === '') !== (row.unit_amount === 0)
}

// A blank row is a "+ Add item" tap that went nowhere: dropped, not refused.
export function itemsPayload(rows: ItemRow[]): ExpenseItem[] {
    return rows
        .filter(row => !isBlankItem(row))
        .map(row => ({ name: row.name.trim(), quantity: sentQuantity(row), unit_amount: row.unit_amount, amount: lineTotal(row) }))
}

export function itemsTotal(rows: ItemRow[]) {
    return rows.reduce((sum, row) => sum + lineTotal(row), 0)
}

export function hasHalfItem(rows: ItemRow[]) {
    return rows.some(isHalfItem)
}