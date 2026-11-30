<template>
    <ModalDialog :open="open" @update:open="$emit('update:open', $event)" title="Taak heropenen"
        max-width-class="sm:max-w-lg">
        <div v-if="instance" class="flex flex-col gap-4">
            <p class="text-sm text-gray-600 dark:text-slate-300">
                Deze taak heeft {{ machineWord }} {{ sentenceList }} aangemaakt toen de monteur hem sloot. Als je de
                taak wilt heropenen, wil je dan ook {{ oneMachine ? 'de machine' : 'de machines' }} weer verwijderen?
            </p>
            <p v-if="instance.signed_by" class="text-sm text-gray-500 dark:text-slate-400">
                De taak is ondertekend; die handtekening vervalt bij het heropenen.
            </p>

            <div class="flex flex-col gap-2">
                <div v-if="!oneMachine" class="flex gap-2">
                    <button v-for="choice in CHOICES" :key="choice.key" type="button" @click="choose(choice.key)"
                        class="px-3 py-1 rounded-lavoro-sm text-xs font-medium ring-1 ring-inset transition-colors"
                        :class="state === choice.key
                            ? 'bg-lavoro-blue text-white ring-lavoro-blue'
                            : 'text-gray-600 ring-gray-300 hover:bg-gray-50 dark:text-slate-300 dark:ring-slate-600 dark:hover:bg-slate-800'">
                        {{ choice.label }}
                    </button>
                </div>
                <ul class="flex flex-col divide-y divide-gray-100 dark:divide-slate-800">
                    <li v-for="machine in rows" :key="machine.id">
                        <label class="flex items-center gap-3 py-2 cursor-pointer" :class="{ 'pl-7': machine.nested }">
                            <input type="checkbox" :checked="selected.has(machine.id)" @change="toggle(machine)"
                                class="cursor-pointer size-4 accent-lavoro-blue dark:accent-lavoro-blue">
                            <span class="text-sm text-gray-800 dark:text-slate-200">{{ machine.label }}</span>
                        </label>
                    </li>
                </ul>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-3">
                <button type="button" @click="$emit('update:open', false)"
                    class="text-sm text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200">
                    Annuleren
                </button>
                <button type="button" @click="$emit('confirm', [...selected])"
                    class="px-4 py-1.5 rounded-lavoro-sm text-sm text-white hover:opacity-90 transition-opacity"
                    :class="selected.size ? 'bg-red-600' : 'bg-lavoro-blue'">
                    {{ confirmLabel }}
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'

const props = defineProps({
    open: { type: Boolean, default: false },
    instance: { type: Object, default: null },
})

defineEmits(['update:open', 'confirm'])

const CHOICES = [
    { key: 'all', label: 'Alle' },
    { key: 'none', label: 'Geen' },
]

const machines = computed(() => props.instance?.delivered_machines ?? [])
const ids = computed(() => new Set(machines.value.map(machine => machine.id)))

/** A part sits under its bundle; the bundle and the plain machines are what the taak delivered. */
const rows = computed(() => {
    const roots = machines.value.filter(machine => !ids.value.has(machine.parent_asset_id))

    return roots.flatMap(root => [
        { ...root, nested: false },
        ...machines.value
            .filter(machine => machine.parent_asset_id === root.id)
            .map(part => ({ ...part, nested: true })),
    ])
})

const delivered = computed(() => rows.value.filter(row => !row.nested))
const oneMachine = computed(() => machines.value.length === 1)
const machineWord = computed(() => (delivered.value.length === 1 ? 'machine' : 'machines'))

const sentenceList = computed(() => {
    const labels = delivered.value.map(machine => machine.label)

    return labels.length < 2 ? labels.join('') : labels.slice(0, -1).join(', ') + ' en ' + labels.at(-1)
})

const selected = ref(new Set())

watch(() => [props.open, props.instance?.id], () => {
    selected.value = new Set()
})

const state = computed(() => {
    if (selected.value.size === 0) return 'none'

    return selected.value.size === machines.value.length ? 'all' : null
})

function choose(key) {
    const everything = key === 'all' && state.value !== 'all'

    selected.value = new Set(everything ? machines.value.map(machine => machine.id) : [])
}

/** A bundle goes with its parts, so ticking it ticks them and leaving a part takes the bundle off. */
function toggle(machine) {
    const next = new Set(selected.value)
    const parts = machines.value.filter(part => part.parent_asset_id === machine.id).map(part => part.id)

    if (next.has(machine.id)) {
        next.delete(machine.id)
        parts.forEach(id => next.delete(id))
        next.delete(machine.parent_asset_id)
    } else {
        next.add(machine.id)
        parts.forEach(id => next.add(id))
    }

    selected.value = next
}

const confirmLabel = computed(() => {
    if (!selected.value.size) return oneMachine.value ? 'Heropenen, machine houden' : 'Heropenen, machines houden'

    return selected.value.size === 1
        ? 'Heropenen en 1 machine verwijderen'
        : `Heropenen en ${selected.value.size} machines verwijderen`
})
</script>
