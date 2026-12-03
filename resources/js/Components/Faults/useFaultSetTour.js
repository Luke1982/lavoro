import { nextTick, ref } from 'vue'
import { cloneDeep } from 'lodash'
import { useTour } from '@/Composables/useTour'
import { allowance, newKey, nlNumber } from './faultEditor'
import { CHECK_SIZE, GROUP_Z, gridSpot, sameUnit } from './faultCanvas'

/**
 * What the fault editor offers its rondleiding. It shows the person's own set:
 * two of its keurpunten, of the same unit where it can, play the example. They
 * go into an example group, get a comparison, rules and readings, and when a
 * chapter ends the canvas, the panel and the readings are as they were.
 *
 * While it runs `touring` is true, so nothing the tour does counts as a change
 * to save.
 *
 * The ghost of a keurpunt being dragged takes about this long to land.
 */
const GHOST_LANDS_AFTER = 3600
const EXAMPLE_GROUP = 'tour-group'
const EXAMPLE_EDGE = 'tour-edge'
const MARGIN = 24

export function useFaultSetTour({ flow, canvasRef, panel, readings, select, selectEdge, regroup, freeSpot, addComparison }) {
    const touring = ref(false)
    let cast = null
    let timers = []

    const later = (milliseconds, fn) => timers.push(setTimeout(fn, milliseconds))

    function clearTimers() {
        timers.forEach(clearTimeout)
        timers = []
    }

    const checkNodes = () => flow.nodes.value.filter(node => node.type === 'faultCheck')

    /** Two keurpunten with a nominal value, of one unit if the set has such a pair: only those may be compared. */
    function pickCast() {
        const measured = checkNodes().filter(node => node.data.nominal !== null)
        for (const first of measured) {
            const second = measured.find(other => other.id !== first.id && sameUnit(first, other))
            if (second) return { first: first.id, second: second.id, comparable: true }
        }

        return measured.length > 1 ? { first: measured[0].id, second: measured[1].id, comparable: false } : null
    }

    function snapshot() {
        return {
            nodes: flow.nodes.value.map(node => ({
                id: node.id,
                type: node.type,
                position: { ...node.position },
                parentNode: node.parentNode,
                deletable: node.deletable,
                zIndex: node.zIndex,
                style: { ...node.style },
                data: cloneDeep(node.data),
            })),
            edges: flow.edges.value.map(edge => ({
                id: edge.id,
                source: edge.source,
                target: edge.target,
                sourceHandle: edge.sourceHandle,
                targetHandle: edge.targetHandle,
                data: cloneDeep(edge.data),
            })),
            selectedNodes: flow.getSelectedNodes.value.map(node => node.id),
            selectedEdges: flow.getSelectedEdges.value.map(edge => edge.id),
            panel: panel.value,
            readings: { ...readings.value },
        }
    }

    function restore(kept) {
        clearTimers()
        flow.removeSelectedNodes(flow.getSelectedNodes.value)
        flow.removeSelectedEdges(flow.getSelectedEdges.value)
        flow.setNodes(cloneDeep(kept.nodes))
        flow.setEdges(cloneDeep(kept.edges))
        panel.value = kept.panel
        readings.value = kept.readings
        nextTick(() => {
            flow.addSelectedNodes(kept.selectedNodes.map(id => flow.findNode(id)).filter(Boolean))
            flow.addSelectedEdges(kept.selectedEdges.map(id => flow.findEdge(id)).filter(Boolean))
        })
    }

    /** A step's change to the canvas, undone by putting back what was there before it; nothing in a set with too few keurpunten to show it with. */
    function step(change) {
        if (!cast) return null
        const before = snapshot()
        change()

        return () => restore(before)
    }

    function keepCanvas() {
        const kept = { ...snapshot(), viewport: flow.getViewport() }
        cast = pickCast()
        touring.value = true

        return () => {
            restore(kept)
            flow.setViewport(kept.viewport)
            touring.value = false
            cast = null
        }
    }

    function focus(...ids) {
        later(80, () => flow.fitView({ nodes: ids.filter(Boolean), padding: 0.4, maxZoom: 1, duration: 400 }))
    }

    /** Takes keurpunten out of their group to a row below everything, where a person would drag them. */
    function loosen(...ids) {
        const grouped = ids.map(id => flow.findNode(id)).filter(node => node?.parentNode)
        if (!grouped.length) return
        const start = freeSpot()
        regroup(grouped.map((node, index) => ({ id: node.id, at: gridSpot(start, index), group: null })))
    }

    /** The two keurpunten loose below everything, one above the other: their ports are on the right, so the line between them runs beside both. */
    function apart() {
        const first = flow.findNode(cast.first)
        const second = flow.findNode(cast.second)
        const distance = CHECK_SIZE.height + 100
        if (!first.parentNode && !second.parentNode && second.position.x === first.position.x && second.position.y - first.position.y === distance) return
        const start = freeSpot()
        regroup([
            { id: cast.first, at: start, group: null },
            { id: cast.second, at: { x: start.x, y: start.y + distance }, group: null },
        ])
    }

    function ensureExampleGroup() {
        if (flow.findNode(EXAMPLE_GROUP)) return
        const width = 2 * (CHECK_SIZE.width + MARGIN) + MARGIN
        const height = CHECK_SIZE.height + 80
        flow.setNodes([
            {
                id: EXAMPLE_GROUP,
                type: 'faultGroup',
                position: freeSpot(),
                deletable: false,
                zIndex: GROUP_Z,
                style: { width: width + 'px', height: height + 'px' },
                data: { name: 'Voorbeeldgroep', combine: 'strictest', rules: [{ uid: newKey('r'), kind: 'relative', value: '5' }], tint: 1, width, height },
            },
            ...flow.nodes.value,
        ])
    }

    function intoExampleGroup(...ids) {
        const group = flow.findNode(EXAMPLE_GROUP)
        regroup(ids.map((id, index) => ({
            id,
            at: { x: group.position.x + MARGIN + index * (CHECK_SIZE.width + MARGIN), y: group.position.y + 56 },
            group,
        })))
    }

    /** The fault of a keurpunt where it stands: its group's, or its own. Gives it 5% when there is none, so the example has one. */
    function faultOf(id) {
        const node = flow.findNode(id)
        const owner = node.data.group ? flow.findNode(node.data.group) : node
        if (allowance(owner.data, node.data.nominal) === null) {
            flow.updateNodeData(owner.id, { rules: [{ uid: newKey('r'), kind: 'relative', value: '5' }] })
        }

        return allowance(flow.findNode(owner.id).data, node.data.nominal)
    }

    const selectFirst = () => step(() => {
        loosen(cast.first)
        select(cast.first)
        focus(cast.first)
    })

    /** Percent and a fixed number side by side, the strictest winning: the fixed one is a little tighter. */
    const ownRules = () => step(() => {
        loosen(cast.first)
        const nominal = flow.findNode(cast.first).data.nominal
        const fixed = Number((Math.abs(nominal) * 0.03 || 1).toPrecision(1))
        flow.updateNodeData(cast.first, {
            combine: 'strictest',
            rules: [
                { uid: newKey('r'), kind: 'relative', value: '5' },
                { uid: newKey('r'), kind: 'absolute', value: nlNumber(fixed) },
            ],
        })
        select(cast.first)
    })

    const showGroup = () => step(() => {
        ensureExampleGroup()
        select(EXAMPLE_GROUP)
        focus(EXAMPLE_GROUP, cast.first, cast.second)
    })

    const fillGroupLater = () => step(() => {
        ensureExampleGroup()
        loosen(cast.first, cast.second)
        later(GHOST_LANDS_AFTER, () => {
            intoExampleGroup(cast.first, cast.second)
            select(EXAMPLE_GROUP)
        })
    })

    const groupFilled = () => step(() => {
        ensureExampleGroup()
        intoExampleGroup(cast.first, cast.second)
        select(EXAMPLE_GROUP)
        focus(EXAMPLE_GROUP)
    })

    const selectGroupedFirst = () => step(() => {
        ensureExampleGroup()
        intoExampleGroup(cast.first, cast.second)
        select(cast.first)
    })

    function exampleComparison() {
        apart()
        if (cast.comparable && !flow.findEdge(EXAMPLE_EDGE)) addComparison(cast.first, cast.second, EXAMPLE_EDGE)
    }

    const looseSide = () => step(() => {
        apart()
        flow.removeSelectedNodes(flow.getSelectedNodes.value)
        focus(cast.first, cast.second)
    })

    const connectLater = () => step(() => {
        apart()
        later(GHOST_LANDS_AFTER, () => {
            exampleComparison()
            nextTick(() => selectEdge(EXAMPLE_EDGE))
        })
    })

    const selectComparison = () => step(() => {
        exampleComparison()
        nextTick(() => selectEdge(EXAMPLE_EDGE))
        focus(cast.first, cast.second)
    })

    const dormantComparison = () => step(() => {
        exampleComparison()
        ensureExampleGroup()
        intoExampleGroup(cast.first)
        nextTick(() => selectEdge(EXAMPLE_EDGE))
        focus(EXAMPLE_GROUP, cast.second)
    })

    const showTrial = () => step(() => {
        flow.removeSelectedNodes(flow.getSelectedNodes.value)
        flow.removeSelectedEdges(flow.getSelectedEdges.value)
        panel.value = 'trial'
    })

    /** The first keurpunt read well outside its fault, the second spot on. */
    const fillReadings = () => step(() => {
        const first = flow.findNode(cast.first).data
        const second = flow.findNode(cast.second).data
        const over = faultOf(cast.first) * 2
        panel.value = 'trial'
        readings.value = {
            ...readings.value,
            [first.service_check_id]: nlNumber(first.nominal + over),
            [second.service_check_id]: nlNumber(second.nominal),
        }
        focus(cast.first, cast.second)
    })

    const inCanvas = selector => () => (cast ? canvasRef.value?.querySelector(selector()) ?? null : null)
    const node = which => inCanvas(() => `.vue-flow__node[data-id="${cast[which]}"]`)

    useTour('afwijkingen', {
        keepCanvas,
        selectFirst,
        ownRules,
        showGroup,
        fillGroupLater,
        groupFilled,
        selectGroupedFirst,
        looseSide,
        connectLater,
        selectComparison,
        dormantComparison,
        showTrial,
        fillReadings,
    }, {
        spots: {
            'faults.node.first': node('first'),
            'faults.node.second': node('second'),
            'faults.handle.first': inCanvas(() => `.vue-flow__node[data-id="${cast.first}"] .vue-flow__handle`),
            'faults.handle.second': inCanvas(() => `.vue-flow__node[data-id="${cast.second}"] .vue-flow__handle`),
            'faults.node.group': inCanvas(() => `.vue-flow__node[data-id="${EXAMPLE_GROUP}"]`),
            'faults.edge': inCanvas(() => `.vue-flow__edge[data-id="${EXAMPLE_EDGE}"]`),
        },
    })

    return { touring, clearTimers }
}
