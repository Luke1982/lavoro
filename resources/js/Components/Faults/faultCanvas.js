import { newKey, withUnit } from './faultEditor'

/**
 * The fault canvas as vue-flow nodes and edges, built from what the server
 * sends (FaultCanvas::forEditor). A keurpunt is a node "c<service check id>",
 * a group a node under its own key; a keurpunt in a group is its child, placed
 * relative to it.
 */
export const CHECK_SIZE = { width: 176, height: 92 }

/** Groups lie under the keurpunten, so a keurpunt dragged over one stays on top and can be picked up again. */
export const GROUP_Z = 0
export const CHECK_Z = 10

/** Room between what is on the canvas and what is added below it. */
export const GAP = 60

/** How many keurpunten fit in one row when they are laid out on their own. */
export const ROW_LENGTH = 5

export const checkNodeId = serviceCheckId => 'c' + serviceCheckId

const withUids = rules => (rules ?? []).map(rule => ({ uid: newKey('r'), kind: rule.kind, value: String(rule.value ?? '') }))

/** Where the nth of a row of new keurpunten goes, starting at a spot. */
export function gridSpot(start, index) {
    return {
        x: start.x + (index % ROW_LENGTH) * (CHECK_SIZE.width + 24),
        y: start.y + Math.floor(index / ROW_LENGTH) * (CHECK_SIZE.height + 24),
    }
}

export function buildNodes(canvas) {
    const groups = new Map(canvas.groups.map(group => [group.key, group]))

    return [
        ...canvas.groups.map(group => ({
            id: group.key,
            type: 'faultGroup',
            position: { x: group.x, y: group.y },
            deletable: false,
            zIndex: GROUP_Z,
            style: { width: group.width + 'px', height: group.height + 'px' },
            data: {
                name: group.name, combine: group.combine, rules: withUids(group.rules),
                tint: group.tint ?? 0, width: group.width, height: group.height,
            },
        })),
        ...canvas.checks.map(check => {
            const group = check.group ? groups.get(check.group) : null

            return {
                id: checkNodeId(check.service_check_id),
                type: 'faultCheck',
                position: group ? { x: check.x - group.x, y: check.y - group.y } : { x: check.x, y: check.y },
                parentNode: group ? group.key : undefined,
                deletable: false,
                zIndex: CHECK_Z,
                data: {
                    service_check_id: check.service_check_id, name: check.name,
                    nominal: check.nominal, unit: check.unit, unit_id: check.unit_id,
                    check_group: check.check_group, group: group ? group.key : null,
                    combine: check.combine, rules: withUids(check.rules),
                },
            }
        }),
    ]
}

export function buildEdges(canvas) {
    const end = (kind, key) => (kind === 'group' ? String(key) : checkNodeId(key))

    return canvas.comparisons.map(comparison => ({
        id: comparison.key,
        source: end(comparison.kind, comparison.first),
        target: end(comparison.kind, comparison.second),
        sourceHandle: 'port',
        targetHandle: 'port',
        data: { kind: comparison.kind, combine: comparison.combine, rules: withUids(comparison.rules) },
    }))
}

/** Two keurpunten measure in the same unit: they may be compared, and paired between groups. */
export const sameUnit = (first, second) => (first.data.unit_id ?? null) === (second.data.unit_id ?? null)

/** "Zuigdruk · 9,5 bar": a keurpunt node as the panel names it. */
export const checkLabel = node => `${node.data.name} · ${withUnit(node.data.nominal, node.data.unit)}`

/**
 * The pairs FaultEvaluator makes between two groups: keurpunten of equal
 * nominal value and unit, each used once; the rest have no partner.
 */
export function pairsBetween(firsts, seconds) {
    const used = new Set()
    const pairs = []
    const unpaired = []
    for (const first of firsts) {
        const partner = seconds.find(second => !used.has(second.id) && first.data.nominal !== null
            && second.data.nominal === first.data.nominal && sameUnit(first, second))
        if (!partner) {
            unpaired.push(checkLabel(first))
            continue
        }
        used.add(partner.id)
        pairs.push({ key: first.id + partner.id, nominal: first.data.nominal, unit: first.data.unit })
    }
    seconds.filter(second => !used.has(second.id)).forEach(second => unpaired.push(checkLabel(second)))

    return { pairs, unpaired }
}
