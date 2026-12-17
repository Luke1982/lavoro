/**
 * A booked material line is the material with its pivot: the quantity, the unit it
 * was booked in (material_unit_id, null for the material's own usage unit) and how
 * many of the own unit one of those was (unit_factor). These read the line the way
 * the server's Material::unitName() and lineUnitPrice() do.
 */

/** A number the Dutch way, without trailing zeros: 12, 2,5. */
export function formatQuantity(value) {
    return Number(value ?? 0).toLocaleString('nl-NL', { maximumFractionDigits: 4 })
}

/** Whether booking in a unit takes from stock: a unit that does not say what it holds does not. */
export function countsStock(unit) {
    return unit.factor !== null && unit.factor !== undefined
}

/** How much of the material's own unit one of another unit holds: "12 meter", or that it does not count toward stock. */
export function unitContents(unit, ownName) {
    if (!countsStock(unit)) return 'telt niet mee in de voorraad'

    return [formatQuantity(unit.factor), ownName].filter(Boolean).join(' ')
}

function unitOf(material, id) {
    return id === null || id === undefined ? null : (material?.units ?? []).find(unit => unit.id === id) ?? null
}

/** The name of one of a material's units by id, or of its own usage unit for none. */
export function unitName(material, id) {
    return unitOf(material, id)?.name ?? material?.usage_unit?.name ?? ''
}

/** The name of the unit a line is in. */
export function lineUnitName(line) {
    return unitName(line, line?.pivot?.material_unit_id)
}

/**
 * What one of the line's unit sells for, or undefined when prices are hidden
 * from whoever looks: the unit's own price, or the material's price that many times.
 */
export function lineUnitPrice(line) {
    if (line?.price === undefined) return undefined

    const unit = unitOf(line, line.pivot?.material_unit_id)
    if (unit && unit.price !== null && unit.price !== undefined) return Number(unit.price)

    return Math.round(Number(line.price) * Number(line.pivot?.unit_factor ?? 1) * 100) / 100
}

/** What the line comes to: its quantity times what one of its unit sells for. */
export function lineTotal(line) {
    return Number(line.pivot.quantity) * lineUnitPrice(line)
}
