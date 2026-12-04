/**
 * A letterhead's header, closing and footer as the editor changes them; only a
 * PDF has a closing, printed once below its content. Each is a group; a
 * group holds blocks and other groups and lays them out side by side (a row)
 * or stacked (a column). Every change works on the layout in place, so a
 * reactive layout redraws by itself.
 *
 * A drop says where by ids, never by position: what is dragged leaves its spot
 * first, and every position after it shifts.
 */
/** The parts of a letterhead in the order they are printed, by name; and as a sentence names them. */
export const SECTIONS = { header: 'Kop', closing: 'Slot', footer: 'Voet' }
export const SECTIONS_IN_A_SENTENCE = { header: 'de kop', closing: 'het slot', footer: 'de voet' }

/** The parts this layout has: a mail has no closing. */
export const sectionsOf = layout => Object.keys(SECTIONS).filter(section => layout[section])

export const BLOCK_LABELS = { text: 'Tekst', logo: 'Logo', image: 'Afbeelding', divider: 'Lijn', spacer: 'Ruimte', table: 'Tabel', notice: 'Waarschuwing' }
export const GROUP_LABELS = { group: 'Groep', row: 'Rij', column: 'Kolom' }

export const LIMITS = {
    width: { min: 24, max: 560 },
    height: { min: 4, max: 120 },
    basis: { min: 10, max: 100 },
    column: { min: 5, max: 100 },
    tableRows: { min: 1, max: 20 },
    tableColumns: { min: 1, max: 6 },
}

const MAX_DEPTH = 4
const MAX_CHILDREN = 12

const none = () => ({ top: 0, right: 0, bottom: 0, left: 0 })
const even = space => ({ top: space, right: space, bottom: space, left: space })
const newId = () => Math.random().toString(36).slice(2, 10)

const group = (direction, fields = {}) => ({
    type: 'group', direction, justify: 'start', align_items: direction === 'row' ? 'start' : 'stretch',
    gap: 12, background: null, children: [], ...fields,
})

const tableCell = () => ({ id: newId(), html: '', background: null })
const tableRow = columns => ({ id: newId(), background: null, hide_empty: false, cells: Array.from({ length: columns }, tableCell) })

const NEW = {
    text: () => ({ type: 'text', align: 'left', font_size: null, color: null, letter_spacing: null, html: '<p>Nieuwe tekst</p>' }),
    logo: () => ({ type: 'logo', align: 'left', width: 160 }),
    image: () => ({ type: 'image', align: 'left', width: 120, image_id: null, alt: '', link: '' }),
    divider: () => ({ type: 'divider', color: '#e5e7eb' }),
    spacer: () => ({ type: 'spacer', height: 16 }),
    table: () => ({
        type: 'table', align: 'left', font_size: null, lines: true, line_color: '#b9c2cc', cell_padding: 4,
        widths: [50, 50], rows: [tableRow(2), tableRow(2)],
    }),
    notice: () => ({ type: 'notice', font_size: null, color: null, line_color: '#b9c2cc', html: '<p><strong>Nieuwe waarschuwing</strong></p>' }),
    group: () => ({ ...group('column', { background: '#f3f4f6', gap: 8 }), padding: even(12) }),
    row: () => group('row', { children: [create('column'), create('column')] }),
    column: () => group('column', { gap: 8 }),
}

/** A new element of a kind from the palette: a block, or a group set up as a group, a row or a column. */
function create(kind) {
    return { id: newId(), basis: null, padding: none(), margin: none(), ...NEW[kind]() }
}

export function clamp(value, { min, max }) {
    return Math.min(max, Math.max(min, Math.round(value)))
}

export const isGroup = node => node.type === 'group'

/** The element with this id and where it sits: its part of the letterhead, its parent, its place there, and how deep it is. */
export function locate(layout, id) {
    const search = (node, parent, index, depth) => {
        if (node.id === id) return { node, parent, index, depth }
        if (!isGroup(node)) return null
        for (const [childIndex, child] of node.children.entries()) {
            const found = search(child, node, childIndex, depth + 1)
            if (found) return found
        }
        return null
    }

    for (const section of sectionsOf(layout)) {
        const found = search(layout[section], null, 0, 0)
        if (found) return { ...found, section }
    }
    return null
}

/** How many levels a node takes up: one for a block, a group one more than what it holds, and at least room for that. */
function height(node) {
    return isGroup(node) ? 1 + Math.max(1, ...node.children.map(height)) : 1
}

function contains(node, id) {
    return node.id === id || (isGroup(node) && node.children.some(child => contains(child, id)))
}

function take(layout, id) {
    const { parent, index } = locate(layout, id)
    return parent.children.splice(index, 1)[0]
}

/**
 * What is dragged: { kind: 'new', type } with a block type or a group kind, or
 * { kind: 'node', id }. Where it lands: { kind: 'into', parentId, beforeId }
 * (null for the end), or { kind: 'beside', id, side: 'left' | 'right' } to put
 * it next to an element in a column, which wraps the two in a new row.
 */
export function canDrop(layout, dragged, target) {
    const moving = dragged.kind === 'node' ? locate(layout, dragged.id)?.node : create(dragged.type)
    if (!moving) return false

    if (target.kind === 'into') {
        const parent = locate(layout, target.parentId)
        if (!parent || contains(moving, parent.node.id)) return false
        const staysInParent = parent.node.children.some(child => child.id === moving.id)
        return (staysInParent || parent.node.children.length < MAX_CHILDREN)
            && parent.depth + height(moving) <= MAX_DEPTH
    }

    const beside = locate(layout, target.id)
    if (!beside?.parent || contains(moving, beside.node.id) || contains(beside.node, moving.id)) return false
    return beside.depth + Math.max(height(moving), height(beside.node)) <= MAX_DEPTH
}

/** Returns the id of what landed, to select it. */
export function drop(layout, dragged, target) {
    if (!canDrop(layout, dragged, target)) return null
    if (dragged.kind === 'node' && target.kind === 'into' && target.beforeId === dragged.id) return dragged.id

    const landed = dragged.kind === 'node' ? take(layout, dragged.id) : create(dragged.type)

    if (target.kind === 'into') {
        const children = locate(layout, target.parentId).node.children
        const index = children.findIndex(child => child.id === target.beforeId)
        children.splice(index === -1 ? children.length : index, 0, landed)
        return landed.id
    }

    const { node, parent, index } = locate(layout, target.id)
    const pair = target.side === 'left' ? [landed, node] : [node, landed]
    parent.children.splice(index, 1, { ...create('row'), children: pair })
    return landed.id
}

export function remove(layout, id) {
    take(layout, id)
}

/** Takes a group away and leaves what was in it in its place. */
export function ungroup(layout, id) {
    const { node, parent, index } = locate(layout, id)
    parent.children.splice(index, 1, ...node.children)
}

export function canUngroup(layout, id) {
    const found = locate(layout, id)
    return !!found?.parent && isGroup(found.node)
        && found.parent.children.length - 1 + found.node.children.length <= MAX_CHILDREN
}

/**
 * Moves the border between an element in a row and the next by a share of
 * the row's width. Every element in the row gets the share it has on screen
 * first, so nothing else moves.
 */
export function resizeShares(row, leftIndex, startShares, deltaPercent) {
    const pair = startShares[leftIndex] + startShares[leftIndex + 1]
    const limit = { min: LIMITS.basis.min, max: pair - LIMITS.basis.min }
    row.children.forEach((child, index) => { child.basis = startShares[index] })
    row.children[leftIndex].basis = clamp(startShares[leftIndex] + deltaPercent, limit)
    row.children[leftIndex + 1].basis = pair - row.children[leftIndex].basis
}

/** A box of margin or padding as CSS writes it. */
export const spacing = box => `${box.top}px ${box.right}px ${box.bottom}px ${box.left}px`

/** What a row is made of when it gets another part: columns; and a column: rows. */
const slotKind = group => group.direction === 'row' ? 'column' : 'row'

const isEmptyGroup = node => isGroup(node) && node.children.length === 0

/** One more part in a row or column, as deep as groups may still go. */
export function canAddSlot(layout, group) {
    const found = locate(layout, group.id)
    return group.children.length < MAX_CHILDREN && found.depth + 2 <= MAX_DEPTH
}

export function addSlot(layout, group) {
    if (canAddSlot(layout, group)) group.children.push(create(slotKind(group)))
}

/** Only an empty last part goes: whatever was put in it would go with it. */
export const canRemoveSlot = group => group.children.length > 0 && isEmptyGroup(group.children.at(-1))

export function removeSlot(group) {
    if (canRemoveSlot(group)) group.children.pop()
}

const isEmptyCell = cell => !cell.html || cell.html.replace(/<[^>]*>/g, '').trim() === ''

export const canRemoveTableRow = table => table.rows.length > LIMITS.tableRows.min && table.rows.at(-1).cells.every(isEmptyCell)
export const canRemoveTableColumn = table => table.widths.length > LIMITS.tableColumns.min && table.rows.every(row => isEmptyCell(row.cells.at(-1)))

export function addTableRow(table) {
    if (table.rows.length < LIMITS.tableRows.max) table.rows.push(tableRow(table.widths.length))
}

export function removeTableRow(table) {
    if (canRemoveTableRow(table)) table.rows.pop()
}

/** A column more or less, the widths shared evenly again. */
export function addTableColumn(table) {
    if (table.widths.length >= LIMITS.tableColumns.max) return
    table.rows.forEach(row => row.cells.push(tableCell()))
    table.widths = evenly(table.widths.length + 1)
}

export function removeTableColumn(table) {
    if (!canRemoveTableColumn(table)) return
    table.rows.forEach(row => row.cells.pop())
    table.widths = evenly(table.widths.length - 1)
}

function evenly(count) {
    const width = Math.floor(100 / count)
    return Array.from({ length: count }, (_, index) => index === count - 1 ? 100 - width * index : width)
}

/** Moves the border between two columns of a table, neither getting narrower than allowed. */
export function resizeTableColumns(table, leftIndex, startWidths, deltaPercent) {
    const pair = startWidths[leftIndex] + startWidths[leftIndex + 1]
    const left = clamp(startWidths[leftIndex] + deltaPercent, { min: LIMITS.column.min, max: pair - LIMITS.column.min })
    table.widths = startWidths.map((width, index) => index === leftIndex ? left : index === leftIndex + 1 ? pair - left : width)
}
