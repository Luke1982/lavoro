<template>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <nav aria-label="Kruimelpad" class="flex items-center text-sm">
            <Link href="/servicechecks" class="font-medium text-slate-400">Keurpunten</Link>
            <ChevronRightIcon class="mx-2 size-4 text-gray-400" />
            <Link href="/faultsets" class="font-medium text-slate-400">Maximale afwijkingen</Link>
            <ChevronRightIcon class="mx-2 size-4 text-gray-400" />
            <span class="font-bold text-slate-800 dark:text-slate-100">{{ faultSet.name }}</span>
        </nav>
        <div class="flex items-center gap-2 self-start sm:self-auto">
        <Transition enter-active-class="transition duration-200 ease-out motion-reduce:transition-none" enter-from-class="opacity-0 translate-x-2"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none" leave-to-class="opacity-0 translate-x-2">
            <div v-if="dirty" class="flex items-center gap-2">
                <button type="button"
                    class="rounded-md px-3 py-2 text-sm font-semibold text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-white dark:ring-slate-600 dark:hover:bg-slate-700"
                    @click="discard">
                    Wijzigingen weggooien
                </button>
                <button type="button" :disabled="saving"
                    class="rounded-md bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white shadow-xs hover:opacity-90 disabled:opacity-60"
                    @click="save">
                    Opslaan
                </button>
            </div>
        </Transition>
        <TourButton tour="afwijkingen" />
        </div>
    </div>

    <FaultSetHeader data-tour="faults.header" :fault-set="faultSet" :product-types="productTypes" :can-update="canUpdate" :can-delete="canDelete"
        class="mt-4" @remove="removeSet" />

    <Transition enter-active-class="transition duration-200 motion-reduce:transition-none" enter-from-class="opacity-0 -translate-y-1"
        leave-active-class="transition duration-150 motion-reduce:transition-none" leave-to-class="opacity-0">
        <p v-if="saveError" class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300">
            Niet opgeslagen: {{ saveError }}
        </p>
    </Transition>

    <div v-if="!canvas.checks.length" class="mt-6">
        <BoxComponent>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                De producttypes van deze set hebben nog geen keurpunten van het type ‘Een getal’. Maak ze aan onder
                <Link href="/servicechecks" class="font-semibold text-lavoro-blue">Keurpunten</Link>,
                met een nominale waarde en eenheid; daarna stel je hier hun maximale afwijking in.
            </p>
        </BoxComponent>
    </div>

    <div v-else class="mt-5 flex flex-col gap-4 lg:h-[78vh] lg:flex-row">
        <div ref="canvasRef" data-tour="faults.canvas"
            class="relative h-[70vh] min-w-0 flex-1 overflow-hidden rounded-lg border border-gray-200 bg-slate-50 lg:h-auto dark:border-slate-700 dark:bg-slate-900">
            <VueFlow :id="FLOW_ID" :nodes="initialNodes" :edges="initialEdges" :node-types="nodeTypes"
                :connection-mode="ConnectionMode.Loose" :is-valid-connection="isValidConnection"
                :nodes-draggable="canUpdate" :nodes-connectable="canUpdate" :elevate-edges-on-select="true"
                :delete-key-code="canUpdate ? ['Backspace', 'Delete'] : null" :min-zoom="0.2"
                :default-edge-options="{ type: 'smoothstep' }"
                @connect="connect" @node-drag-stop="placeAfterDrag" @nodes-initialized="nodesMeasured">
                <Background pattern-color="#cbd5e1" :gap="20" />
                <Controls :show-interactive="false" />
                <MiniMap pannable zoomable />
            </VueFlow>
            <div v-if="canUpdate" class="absolute left-3 top-3 flex max-w-[calc(100%-1.5rem)] items-center gap-3">
                <button type="button" data-tour="faults.addGroup"
                    class="flex shrink-0 items-center gap-1.5 rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 transition-colors hover:bg-slate-50 dark:bg-slate-800 dark:text-white dark:ring-slate-600"
                    @click="addGroup">
                    <PlusIcon class="size-4" />
                    Groep toevoegen
                </button>
                <p class="hidden text-xs leading-snug text-slate-600 md:block dark:text-slate-300">
                    In een groep geldt alleen de afwijking van de groep. Sleep een bolletje naar een andere groep, of van een los
                    keurpunt naar een ander los keurpunt, om ze onderling te vergelijken.
                </p>
            </div>
            <Transition enter-active-class="transition duration-200 motion-reduce:transition-none" enter-from-class="opacity-0 translate-y-2"
                leave-active-class="transition duration-300 motion-reduce:transition-none" leave-to-class="opacity-0">
                <p v-if="notice" role="status"
                    class="absolute bottom-4 left-1/2 z-10 max-w-md -translate-x-1/2 rounded-lg border border-orange-300 bg-orange-50 px-3.5 py-2 text-center text-sm font-medium text-orange-900 shadow-sm">
                    {{ notice }}
                </p>
            </Transition>
        </div>

        <aside aria-label="Instellingen" data-tour="faults.panel"
            class="shrink-0 overflow-y-auto rounded-lg bg-white p-4 shadow-sm lg:w-96 dark:bg-slate-800">
            <SegmentedToggle v-model="panel" :options="panels" class="mb-4" data-tour="faults.panel.tabs" />
            <Transition mode="out-in" enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
                enter-from-class="opacity-0 translate-y-1" leave-active-class="transition duration-100 ease-in motion-reduce:transition-none"
                leave-to-class="opacity-0">
                <FaultTrial v-if="panel === 'trial'" key="trial" v-model:readings="readings" :checks="trialChecks"
                    :results="results" :error="trialError" :blocked-outcomes="blockedOutcomes" />
                <div v-else :key="selectionKey" class="space-y-5">
                    <template v-if="selected?.kind === 'group'">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Groep</p>
                            <input :value="selected.node.data.name" type="text" :readonly="!canUpdate" aria-label="Naam van de groep"
                                class="mt-1 block w-full rounded-md border-0 px-2 py-1.5 text-lg font-bold text-slate-900 ring-1 ring-inset ring-transparent transition-shadow hover:ring-slate-200 focus:ring-2 focus:ring-lavoro-blue dark:bg-transparent dark:text-white dark:hover:ring-slate-600"
                                @input="updateNodeData(selected.node.id, { name: $event.target.value })">
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ membersText(selected.node.id) }}</p>
                            <div v-if="canUpdate" class="mt-3 flex gap-1.5" role="group" aria-label="Kleur">
                                <button v-for="(tint, index) in GROUP_TINTS" :key="index" type="button" :aria-label="`Kleur ${index + 1}`"
                                    :aria-pressed="(selected.node.data.tint ?? 0) === index"
                                    class="size-5 rounded-full border-2 transition-transform duration-200 hover:scale-110"
                                    :class="(selected.node.data.tint ?? 0) === index ? 'scale-110 ring-2 ring-lavoro-blue ring-offset-1' : ''"
                                    :style="{ borderColor: tint.border, background: tint.background }"
                                    @click="updateNodeData(selected.node.id, { tint: index })" />
                            </div>
                        </div>
                        <FaultRuleSet :set="selected.node.data" :unit="groupUnit(selected.node.id)"
                            :nominal="membersOf(selected.node.id)[0]?.data.nominal ?? null" :readonly="!canUpdate"
                            title="Maximale afwijking van de groep" @update:set="set => updateNodeData(selected.node.id, set)" />
                        <div v-if="membersOf(selected.node.id).length">
                            <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Wat dat per keurpunt betekent</p>
                            <table class="w-full text-sm" data-tour="faults.group.members">
                                <thead>
                                    <tr class="text-left text-xs text-slate-500 dark:text-slate-400">
                                        <th scope="col" class="py-1 font-medium">Keurpunt</th>
                                        <th scope="col" class="py-1 pl-3 text-right font-medium">Max</th>
                                        <th scope="col" class="py-1 pl-3 text-right font-medium">Toegestaan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                                    <tr v-for="member in membersOf(selected.node.id)" :key="member.id" class="text-slate-800 dark:text-slate-200">
                                        <td class="py-1.5 pr-2">{{ checkLabel(member) }}</td>
                                        <td class="whitespace-nowrap py-1.5 pl-3 text-right tabular-nums">{{ nlNumber(allowance(selected.node.data, member.data.nominal)) }}</td>
                                        <td class="whitespace-nowrap py-1.5 pl-3 text-right tabular-nums">{{ rangeText(selected.node.data, member.data) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="text-sm text-slate-500 dark:text-slate-400">Sleep keurpunten in deze groep.</p>
                        <FaultComparisonList :items="comparisonsOf(selected.node.id)" @select="selectEdge" />
                        <button v-if="canUpdate" type="button" class="text-sm font-medium text-red-600 hover:underline" @click="removeGroup(selected.node.id)">
                            Groep verwijderen
                        </button>
                    </template>

                    <template v-else-if="selected?.kind === 'check'">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                {{ selected.node.data.check_group ?? 'Keurpunt' }}
                            </p>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ selected.node.data.name }}</h2>
                            <NominalField data-tour="faults.check.nominal" class="mt-1 text-sm" :nominal="selected.node.data.nominal"
                                :unit-id="selected.node.data.unit_id" :unit="selected.node.data.unit" :units="units"
                                :readonly="!canUpdateChecks" :errors="nominalErrors" @save="changes => saveNominal(selected.node, changes)" />
                        </div>
                        <p v-if="selected.node.data.nominal === null"
                            class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                            Zonder nominale waarde kan er geen afwijking op.
                            {{ canUpdateChecks ? 'Vul hem hierboven in.' : 'Vraag iemand die keurpunten mag wijzigen om hem in te vullen.' }}
                        </p>
                        <template v-if="selected.node.data.group">
                            <div data-tour="faults.check.inGroup" class="rounded-lg bg-lavoro-lightblue px-3 py-2.5 text-sm text-slate-700 dark:bg-slate-700/60 dark:text-slate-200">
                                <p>
                                    Zit in groep <strong>{{ groupData(selected.node.data.group)?.name }}</strong>:
                                    {{ setSummary(groupData(selected.node.data.group), selected.node.data.unit) ?? 'nog geen afwijking' }}.
                                </p>
                                <p class="mt-1 text-slate-500 dark:text-slate-400">
                                    De afwijking stel je in op de groep. Sleep het keurpunt uit de groep om het een eigen afwijking te geven.
                                </p>
                            </div>
                            <div v-if="setSummary(selected.node.data, selected.node.data.unit)" data-tour="faults.check.kept"
                                class="rounded-lg border border-dashed border-slate-300 px-3 py-2.5 text-sm text-slate-600 dark:border-slate-600 dark:text-slate-300">
                                <p class="font-medium">Eigen afwijking bewaard: {{ setSummary(selected.node.data, selected.node.data.unit) }}</p>
                                <p class="text-slate-500 dark:text-slate-400">Geldt niet zolang het keurpunt in de groep zit. Komt het er weer uit, dan geldt deze weer.</p>
                            </div>
                        </template>
                        <template v-else>
                            <FaultRuleSet :set="selected.node.data" :unit="selected.node.data.unit" :nominal="selected.node.data.nominal"
                                :readonly="!canUpdate" title="Eigen maximale afwijking" @update:set="set => updateNodeData(selected.node.id, set)" />
                            <p v-if="!selected.node.data.rules.length" class="text-sm text-slate-500 dark:text-slate-400">
                                Zonder afwijking ziet de monteur alleen de aflezing, zonder goed of fout.
                            </p>
                        </template>
                        <FaultComparisonList :items="comparisonsOf(selected.node.id)" @select="selectEdge" />
                    </template>

                    <template v-else-if="selected?.kind === 'comparison'">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                {{ selected.edge.data.kind === 'group' ? 'Vergelijking tussen groepen' : 'Vergelijking tussen keurpunten' }}
                            </p>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ endName(selected.edge.source) }} ↔ {{ endName(selected.edge.target) }}</h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Hoeveel de afwijkingen van de twee hooguit van elkaar mogen verschillen. Een percentage is van de nominale waarde.
                                {{ selected.edge.data.kind === 'group' ? 'Vergeleken wordt per gelijke nominale waarde en eenheid.' : '' }}
                            </p>
                        </div>
                        <p v-if="isDormant(selected.edge)" data-tour="faults.comparison.dormant" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                            Wacht: een van de twee keurpunten zit nu in een groep. De vergelijking blijft bewaard en geldt weer zodra beide los staan.
                        </p>
                        <FaultRuleSet :set="selected.edge.data" :unit="endUnit(selected.edge)" :nominal="endNominal(selected.edge)"
                            explain-as="difference" :readonly="!canUpdate" title="Maximaal verschil"
                            @update:set="set => updateEdgeData(selected.edge.id, set)" />
                        <div v-if="selected.edge.data.kind === 'group'">
                            <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Paren op gelijke nominale waarde</p>
                            <table v-if="pairsOf(selected.edge).pairs.length" class="w-full text-sm">
                                <thead>
                                    <tr class="text-left text-xs text-slate-500 dark:text-slate-400">
                                        <th scope="col" class="py-1 font-medium">Nominaal</th>
                                        <th scope="col" class="py-1 text-right font-medium">Max verschil</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                                    <tr v-for="pair in pairsOf(selected.edge).pairs" :key="pair.key" class="text-slate-800 dark:text-slate-200">
                                        <td class="py-1.5">{{ withUnit(pair.nominal, pair.unit) }}</td>
                                        <td class="py-1.5 text-right tabular-nums">{{ withUnit(allowance(selected.edge.data, pair.nominal), pair.unit) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p v-else class="text-sm text-slate-500 dark:text-slate-400">Nog geen keurpunten met dezelfde nominale waarde in beide groepen.</p>
                            <p v-if="pairsOf(selected.edge).unpaired.length" class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                Zonder partner, dus niet vergeleken: {{ pairsOf(selected.edge).unpaired.join(', ') }}.
                            </p>
                        </div>
                        <button v-if="canUpdate" type="button" class="text-sm font-medium text-red-600 hover:underline" @click="removeEdges([selected.edge.id])">
                            Vergelijking verwijderen
                        </button>
                    </template>

                    <div v-else class="space-y-2 text-sm text-slate-600 dark:text-slate-300">
                        <p class="font-semibold text-slate-900 dark:text-white">Zo werkt het</p>
                        <p>Een keurpunt in een groep krijgt de afwijking van die groep, en alleen die.</p>
                        <p>Een los keurpunt krijgt een eigen afwijking. Sleep je het in een groep, dan blijft die bewaard en geldt ze weer als je het er later uit haalt.</p>
                        <p>Vergelijken doe je tussen twee groepen (per gelijke nominale waarde) of tussen twee losse keurpunten. Nooit met een keurpunt dat in een groep zit.</p>
                        <p class="pt-2 text-slate-500 dark:text-slate-400">
                            {{ blockingText }}
                            <Link v-if="isAdmin" href="/admin/settings?onderdeel=periodieke-controles" class="font-medium text-lavoro-blue">Instellingen</Link>
                        </p>
                    </div>
                </div>
            </Transition>
        </aside>
    </div>
</template>

<script setup>
import { computed, markRaw, nextTick, onBeforeUnmount, provide, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { debounce } from 'lodash'
import { ConnectionMode, VueFlow, useVueFlow } from '@vue-flow/core'
import { Background } from '@vue-flow/background'
import { Controls } from '@vue-flow/controls'
import { MiniMap } from '@vue-flow/minimap'
import '@vue-flow/core/dist/style.css'
import '@vue-flow/core/dist/theme-default.css'
import '@vue-flow/controls/dist/style.css'
import '@vue-flow/minimap/dist/style.css'
import { ChevronRightIcon, PlusIcon } from '@heroicons/vue/20/solid'
import BoxComponent from '@/Components/BoxComponent.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import FaultCheckNode from '@/Components/Faults/FaultCheckNode.vue'
import FaultComparisonList from '@/Components/Faults/FaultComparisonList.vue'
import FaultGroupNode from '@/Components/Faults/FaultGroupNode.vue'
import FaultRuleSet from '@/Components/Faults/FaultRuleSet.vue'
import NominalField from '@/Components/ServiceChecks/NominalField.vue'
import FaultSetHeader from '@/Components/Faults/FaultSetHeader.vue'
import FaultTrial from '@/Components/Faults/FaultTrial.vue'
import { useFaultSetTour } from '@/Components/Faults/useFaultSetTour'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useLeaveGuard } from '@/Composables/useLeaveGuard'
import {
    FAULT_EDITOR_KEY, GROUP_TINTS, allowance, newKey, nlNumber, setSummary, withUnit,
} from '@/Components/Faults/faultEditor'
import {
    CHECK_SIZE, GAP, GROUP_Z, buildEdges, buildNodes, checkLabel, checkNodeId, gridSpot, pairsBetween, sameUnit,
} from '@/Components/Faults/faultCanvas'

/**
 * The maximum faults of one fault set, drawn: the numeric keurpunten of its
 * product types as blocks, groups as boxes they are dragged into, and
 * comparisons as lines between two loose keurpunten or two groups. The panel sets the rules of what
 * is selected; the trial judges typed readings on the server, by the code that
 * judges a real keuring.
 */
const props = defineProps({
    /** { id, name, product_type_ids } */
    faultSet: { type: Object, required: true },
    canvas: { type: Object, required: true },
    /** Every product type, with the set it is in: [{ id, name, fault_set: { id, name } | null }] */
    productTypes: { type: Array, required: true },
    /** The units of Keurpunten → Eenheden: [{ id, name: symbol }] */
    units: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
    /** May change a keurpunt itself: its nominal value and unit, which every set it is in shares. */
    canUpdateChecks: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
    /** The Dutch outcomes a reading outside its fault holds back, none when that is switched off. */
    blockedOutcomes: { type: Array, required: true },
})

const FLOW_ID = 'faults-' + props.faultSet.id
const nodeTypes = { faultCheck: markRaw(FaultCheckNode), faultGroup: markRaw(FaultGroupNode) }
const isAdmin = computed(() => Boolean(usePage().props.auth?.isAdmin))

const initialNodes = ref(buildNodes(props.canvas))
const initialEdges = ref(buildEdges(props.canvas))

const flow = useVueFlow(FLOW_ID)
const {
    nodes, edges, findNode, findEdge, addEdges, removeEdges, setNodes, setEdges, updateNodeData, updateEdgeData,
    getSelectedNodes, getSelectedEdges, addSelectedEdges, removeSelectedNodes, removeSelectedEdges, addSelectedNodes,
    fitView,
} = flow

const canvasRef = ref(null)
const panel = ref('rules')
const panels = [
    { value: 'rules', label: 'Afwijkingen' },
    { value: 'trial', label: 'Proefmeting' },
]

const results = ref(null)
const trialError = ref(null)
const readings = ref({})
const notice = ref(null)

const groupNodes = computed(() => nodes.value.filter(node => node.type === 'faultGroup'))
const checkNodes = computed(() => nodes.value.filter(node => node.type === 'faultCheck'))

const groupData = key => findNode(key)?.data ?? null
const membersOf = key => checkNodes.value.filter(node => node.data.group === key)
const groupUnit = key => membersOf(key).find(node => node.data.unit)?.data.unit ?? null

provide(FAULT_EDITOR_KEY, {
    panel,
    results,
    canUpdate: props.canUpdate,
    groupData,
    groupUnit,
    resizeGroup(key, width, height) {
        const node = findNode(key)
        if (!node) return
        node.style = { ...node.style, width: width + 'px', height: height + 'px' }
        updateNodeData(key, { width, height })
    },
    groupResized(key) {
        regroupAround(key)
    },
})

/** Where a node stands on the canvas, inside a group or not. */
function absolute(node) {
    const parent = node.parentNode ? findNode(node.parentNode) : null

    return parent
        ? { x: parent.position.x + node.position.x, y: parent.position.y + node.position.y }
        : { x: node.position.x, y: node.position.y }
}

function groupAt(point) {
    return [...groupNodes.value].reverse().find(group => {
        const { x, y } = group.position

        return point.x >= x && point.x <= x + group.data.width && point.y >= y && point.y <= y + group.data.height
    }) ?? null
}

/** Moves keurpunten in or out of a group by where their middle lies now. */
function regroup(changed) {
    if (!changed.length) return
    const moves = new Map(changed.map(move => [move.id, move]))

    setNodes([
        ...nodes.value.filter(node => node.type === 'faultGroup'),
        ...nodes.value.filter(node => node.type === 'faultCheck').map(node => {
            const move = moves.get(node.id)
            if (!move) return node
            const group = move.group

            return {
                ...node,
                parentNode: group ? group.id : undefined,
                position: group ? { x: move.at.x - group.position.x, y: move.at.y - group.position.y } : move.at,
                data: { ...node.data, group: group ? group.id : null },
            }
        }),
    ])
}

function placeAfterDrag({ nodes: dragged }) {
    const changed = []
    for (const moved of dragged) {
        const node = findNode(moved.id)
        if (!node || node.type !== 'faultCheck') continue
        const at = absolute(node)
        const middle = {
            x: at.x + (node.dimensions?.width || CHECK_SIZE.width) / 2,
            y: at.y + (node.dimensions?.height || CHECK_SIZE.height) / 2,
        }
        const group = groupAt(middle)
        if ((group?.id ?? null) !== (node.data.group ?? null)) {
            changed.push({ id: node.id, at, group })
            tellAboutComparisons(node, group)
        }
    }

    regroup(changed)
}

/** After a resize, a keurpunt the box now covers joins it, and one it no longer covers leaves. */
function regroupAround(key) {
    const group = findNode(key)
    const changed = []
    for (const node of checkNodes.value) {
        const at = absolute(node)
        const middle = { x: at.x + CHECK_SIZE.width / 2, y: at.y + CHECK_SIZE.height / 2 }
        const inside = groupAt(middle)
        if (node.data.group === key && inside?.id !== key) changed.push({ id: node.id, at, group: inside })
        if (node.data.group !== key && inside?.id === key) changed.push({ id: node.id, at, group })
    }
    regroup(changed)
}

let noticeTimer = null

function tellAboutComparisons(node, group) {
    const count = edges.value.filter(edge => edge.data.kind === 'check' && (edge.source === node.id || edge.target === node.id)).length
    if (!group || !count) return
    say(`${node.data.name} zit nu in ${group.data.name}. ${count === 1 ? 'Zijn vergelijking wacht' : `Zijn ${count} vergelijkingen wachten`} tot het weer los staat.`)
}

function say(text) {
    notice.value = text
    clearTimeout(noticeTimer)
    noticeTimer = setTimeout(() => { notice.value = null }, 4500)
}

function isValidConnection(connection) {
    const source = findNode(connection.source)
    const target = findNode(connection.target)
    if (!source || !target || source.id === target.id || source.type !== target.type) return false
    if (source.type === 'faultCheck' && (source.data.group || target.data.group)) return false
    if (source.type === 'faultCheck' && !sameUnit(source, target)) return false

    return !edges.value.some(edge => (edge.source === source.id && edge.target === target.id)
        || (edge.source === target.id && edge.target === source.id))
}

function connect(connection) {
    const source = findNode(connection.source)
    const target = findNode(connection.target)
    if (!isValidConnection(connection)) {
        if (source && target && source.type !== target.type) say('Vergelijk een groep met een groep, of een los keurpunt met een los keurpunt.')
        else if (source?.data.group || target?.data.group) say('Een keurpunt in een groep vergelijk je via zijn groep.')
        else if (source && target && !sameUnit(source, target)) say('Twee keurpunten vergelijk je alleen als ze dezelfde eenheid hebben.')

        return
    }

    nextTick(() => selectEdge(addComparison(source.id, target.id)))
}

/** A new comparison between two groups or two loose keurpunten, starting at 2%. */
function addComparison(source, target, id = newKey('n')) {
    addEdges([{
        id,
        source,
        target,
        sourceHandle: 'port',
        targetHandle: 'port',
        data: { kind: findNode(source).type === 'faultGroup' ? 'group' : 'check', combine: 'strictest', rules: [{ uid: newKey('r'), kind: 'relative', value: '2' }] },
    }])

    return id
}

/** Below everything on the canvas, so a new group covers nothing. */
function freeSpot() {
    const placed = nodes.value.filter(node => !node.parentNode)
    if (!placed.length) return { x: 40, y: 40 }
    const bottom = Math.max(...placed.map(node => node.position.y + (node.type === 'faultGroup' ? node.data.height : CHECK_SIZE.height)))

    return { x: Math.min(...placed.map(node => node.position.x)), y: bottom + GAP }
}

function addGroup() {
    const id = newKey('n')
    const count = groupNodes.value.length

    setNodes([
        ...groupNodes.value,
        {
            id,
            type: 'faultGroup',
            position: freeSpot(),
            deletable: false,
            zIndex: GROUP_Z,
            style: { width: '360px', height: '200px' },
            data: { name: `Groep ${count + 1}`, combine: 'strictest', rules: [], tint: count % GROUP_TINTS.length, width: 360, height: 200 },
        },
        ...checkNodes.value,
    ])
    nextTick(() => {
        select(id)
        fitView({ padding: 0.12, maxZoom: 1, duration: 400 })
    })
}

function removeGroup(key) {
    const members = membersOf(key).map(node => node.id)
    setEdges(edges.value.filter(edge => edge.source !== key && edge.target !== key))
    regroup(members.map(id => ({ id, at: absolute(findNode(id)), group: null })))
    setNodes(nodes.value.filter(node => node.id !== key))
}

function select(id) {
    removeSelectedEdges(getSelectedEdges.value)
    removeSelectedNodes(getSelectedNodes.value)
    const node = findNode(id)
    if (node) addSelectedNodes([node])
}

function selectEdge(id) {
    removeSelectedNodes(getSelectedNodes.value)
    removeSelectedEdges(getSelectedEdges.value)
    const edge = findEdge(id)
    if (edge) addSelectedEdges([edge])
}

const selected = computed(() => {
    if (getSelectedEdges.value.length === 1 && !getSelectedNodes.value.length) {
        return { kind: 'comparison', edge: getSelectedEdges.value[0] }
    }
    if (getSelectedNodes.value.length === 1) {
        const node = getSelectedNodes.value[0]

        return { kind: node.type === 'faultGroup' ? 'group' : 'check', node }
    }

    return null
})

const selectionKey = computed(() => (selected.value ? selected.value.kind + (selected.value.node?.id ?? selected.value.edge?.id) : 'none'))

watch(selectionKey, key => {
    if (key !== 'none') panel.value = 'rules'
})

const endName = id => {
    const node = findNode(id)
    if (!node) return ''

    return node.type === 'faultGroup' ? node.data.name : checkLabel(node)
}

const endUnit = edge => (edge.data.kind === 'group' ? groupUnit(edge.source) : findNode(edge.source)?.data.unit ?? null)
const endNominal = edge => (edge.data.kind === 'group'
    ? pairsOf(edge).pairs[0]?.nominal ?? null
    : findNode(edge.source)?.data.nominal ?? findNode(edge.target)?.data.nominal ?? null)

const isDormant = edge => edge.data.kind === 'check'
    && Boolean(findNode(edge.source)?.data.group || findNode(edge.target)?.data.group)

const pairsOf = edge => pairsBetween(membersOf(edge.source), membersOf(edge.target))

function comparisonsOf(id) {
    return edges.value
        .filter(edge => edge.source === id || edge.target === id)
        .map(edge => ({
            id: edge.id,
            other: endName(edge.source === id ? edge.target : edge.source),
            text: (setSummary(edge.data, endUnit(edge)) ?? 'nog geen regels') + (isDormant(edge) ? ' · wacht' : ''),
        }))
}

function membersText(key) {
    const count = membersOf(key).length

    return count === 1 ? '1 keurpunt' : `${count} keurpunten`
}

function rangeText(set, data) {
    const max = allowance(set, data.nominal)
    if (max === null) return '—'

    return `${nlNumber(data.nominal - max)} tot ${withUnit(data.nominal + max, data.unit)}`
}

const blockingText = computed(() => {
    if (!props.blockedOutcomes.length) {
        return 'Een meting buiten de afwijking houdt nu geen uitkomst tegen; ze wordt alleen getoond.'
    }

    return `Valt een meting buiten de afwijking, dan kan ${props.blockedOutcomes.join(', ')} niet.`
})

/** The canvas as the server takes it: positions on the canvas, rules as typed. */
function payload() {
    const set = data => ({
        combine: data.combine,
        rules: data.rules.filter(rule => String(rule.value ?? '').trim() !== '').map(rule => ({ kind: rule.kind, value: rule.value })),
    })
    const endOf = (edge, id) => (edge.data.kind === 'group' ? id : findNode(id)?.data.service_check_id)

    return {
        groups: groupNodes.value.map(node => ({
            key: node.id,
            name: node.data.name,
            x: Math.round(node.position.x),
            y: Math.round(node.position.y),
            width: node.data.width,
            height: node.data.height,
            tint: node.data.tint ?? 0,
            ...set(node.data),
        })),
        checks: checkNodes.value.map(node => {
            const at = absolute(node)

            return {
                service_check_id: node.data.service_check_id,
                group: node.data.group,
                x: Math.round(at.x),
                y: Math.round(at.y),
                ...set(node.data),
            }
        }),
        comparisons: edges.value.map(edge => ({
            key: edge.id,
            kind: edge.data.kind,
            first: endOf(edge, edge.source),
            second: endOf(edge, edge.target),
            ...set(edge.data),
        })),
    }
}

const current = computed(() => JSON.stringify(payload()))
const savedState = ref(null)
const { touring, clearTimers: clearTourTimers } = useFaultSetTour({
    flow, canvasRef, panel, readings, select, selectEdge, regroup, freeSpot, addComparison,
})

const dirty = computed(() => props.canUpdate && !touring.value && savedState.value !== null && current.value !== savedState.value)

/** Keurpunten that joined with a new product type are only measured once they render; then the view takes them in. */
let fitWhenMeasured = false

/** The first time the canvas is measured it is shown whole and taken as saved; later, new keurpunten are brought into view. */
async function nodesMeasured() {
    if (savedState.value === null) {
        await fitView({ padding: 0.12, maxZoom: 1 })
        savedState.value = current.value
    } else if (fitWhenMeasured) {
        fitWhenMeasured = false
        fitView({ padding: 0.12, maxZoom: 1, duration: 400 })
    }
}

const saving = ref(false)
const saveError = ref(null)

function save() {
    saving.value = true
    saveError.value = null
    const sent = current.value
    router.put(`/faultsets/${props.faultSet.id}/canvas`, payload(), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => { savedState.value = sent },
        onError: errors => { saveError.value = Object.values(errors)[0] },
        onFinish: () => { saving.value = false },
    })
}

const nominalErrors = ref({})

/**
 * A nominal value and unit belong to the keurpunt, not to the canvas: they are
 * saved at once, for every set the keurpunt is in, and the block takes back
 * what the server made of them. Unsaved rules on the canvas stay as they are.
 */
function saveNominal(node, changes) {
    router.put(`/servicechecks/${node.data.service_check_id}/nominal`, {
        nominal: node.data.nominal,
        measurement_unit_id: node.data.unit_id,
        ...changes,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            nominalErrors.value = {}
            const check = props.canvas.checks.find(item => item.service_check_id === node.data.service_check_id)
            if (check) updateNodeData(node.id, { nominal: check.nominal, unit: check.unit, unit_id: check.unit_id })
        },
        onError: errors => { nominalErrors.value = errors },
    })
}

function discard() {
    setNodes(buildNodes(props.canvas))
    setEdges(buildEdges(props.canvas))
    nextTick(() => { savedState.value = current.value })
}

function removeSet() {
    if (!confirm(`Weet je zeker dat je de set ‘${props.faultSet.name}’ wilt verwijderen? De producttypes houden dan geen maximale afwijkingen over.`)) return
    savedState.value = current.value
    router.delete(`/faultsets/${props.faultSet.id}`)
}

/**
 * Other product types bring other keurpunten. New ones join the canvas loose,
 * keurpunten no longer in the set leave it with their comparisons, and what
 * was being drawn stays as it was.
 */
watch(() => props.canvas.checks.map(check => check.service_check_id).join(','), (now, before) => {
    if (!before) {
        initialNodes.value = buildNodes(props.canvas)
        initialEdges.value = buildEdges(props.canvas)
        return
    }
    const wasClean = !dirty.value
    const present = new Set(props.canvas.checks.map(check => checkNodeId(check.service_check_id)))
    const gone = new Set(checkNodes.value.filter(node => !present.has(node.id)).map(node => node.id))
    setEdges(edges.value.filter(edge => !gone.has(edge.source) && !gone.has(edge.target)))
    setNodes(nodes.value.filter(node => !gone.has(node.id)))
    const start = freeSpot()
    const added = buildNodes({
        groups: [],
        checks: props.canvas.checks
            .filter(check => !findNode(checkNodeId(check.service_check_id)))
            .map((check, index) => ({ ...check, group: null, ...gridSpot(start, index) })),
    })
    setNodes([...nodes.value, ...added])
    if (added.length) fitWhenMeasured = true
    if (wasClean) nextTick(() => { savedState.value = current.value })
})

useLeaveGuard(() => dirty.value, 'Je wijzigingen aan de maximale afwijkingen zijn nog niet opgeslagen. Toch weggaan?')

const trialChecks = computed(() => checkNodes.value.map(node => node.data))

/** Only the answer to the latest question counts. */
let trialSequence = 0

const requestTrial = debounce(async () => {
    const sequence = trialSequence
    try {
        const { data } = await axios.post(`/faultsets/${props.faultSet.id}/trial`, {
            ...payload(),
            readings: readings.value,
        })
        if (sequence !== trialSequence) return
        results.value = data
        trialError.value = null
    } catch (error) {
        if (sequence !== trialSequence) return
        const errors = error.response?.data?.errors
        trialError.value = errors ? Object.values(errors).flat()[0] : 'Uitrekenen lukt nu niet. Probeer het zo nog eens.'
    }
}, 250)

/** Moving a block judges nothing differently, so only what the rules depend on is watched. */
const ruleShape = computed(() => {
    const shape = payload()
    const unplaced = item => Object.fromEntries(Object.entries(item).filter(([key]) => key !== 'x' && key !== 'y'))

    return JSON.stringify({ ...shape, groups: shape.groups.map(unplaced), checks: shape.checks.map(unplaced) })
})

watch([ruleShape, readings, panel], () => {
    if (panel.value !== 'trial') return
    trialSequence++
    requestTrial()
}, { deep: true })

/** The look of a comparison line: its rules as a label, its verdict in a trial, dashed while it waits. A line put back new has no label yet, and is styled again. */
const edgeShape = computed(() => JSON.stringify({
    panel: panel.value,
    results: results.value?.comparisons ?? null,
    edges: edges.value.map(edge => [edge.id, edge.data, edge.selected, isDormant(edge), edge.label]),
}))

watch(edgeShape, () => {
    const verdicts = Object.fromEntries((results.value?.comparisons ?? []).map(comparison => [comparison.key, comparison.status]))
    for (const edge of edges.value) {
        const dormant = isDormant(edge)
        const verdict = panel.value === 'trial' ? verdicts[edge.id] : null
        const color = dormant ? '#94a3b8'
            : verdict === 'fail' ? '#dc2626'
                : verdict === 'ok' ? '#16a34a'
                    : edge.selected ? '#2563ff' : '#475569'
        const summary = setSummary(edge.data, endUnit(edge))
        edge.label = dormant ? 'wacht' : 'max ' + (summary ?? '…')
        edge.style = { stroke: color, strokeWidth: edge.selected ? 3 : 2, strokeDasharray: dormant ? '6 5' : undefined, transition: 'stroke 300ms, stroke-width 200ms' }
        edge.labelStyle = { fill: color, fontWeight: 600, fontSize: '12px', fontFamily: 'inherit' }
        edge.labelBgStyle = { fill: verdict === 'fail' ? '#fef2f2' : '#ffffff', stroke: color, strokeWidth: 1.5 }
        edge.labelBgPadding = [8, 4]
        edge.labelBgBorderRadius = 999
    }
}, { immediate: true })

onBeforeUnmount(() => {
    requestTrial.cancel()
    clearTimeout(noticeTimer)
    clearTourTimers()
})
</script>
